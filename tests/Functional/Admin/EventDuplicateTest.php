<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Controller\Admin\EventCrudController;
use App\DataFixtures\OrganizationFixtures;
use App\Entity\Event;
use App\Entity\Feed;
use App\Entity\Image;
use App\Entity\Occurrence;
use App\Entity\Organization;
use App\Entity\Tag;
use App\Tests\Fixtures\TestEventFixtures;
use App\Tests\Fixtures\TestUserFixtures;
use App\Tests\Functional\AbstractAdminTestCase;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;

/**
 * The "duplicate" action opens the new event form with a copy of an event. The copy is saved only when the form is
 * submitted, and then it is independent of the source event.
 */
final class EventDuplicateTest extends AbstractAdminTestCase
{
    private const string SOURCE_TITLE = 'Org A Event 1';
    private const string COPY_TITLE = 'Kopi: Org A Event 1';

    private string $imageDir;
    private string $filePrefix;
    private int $sourceId;
    private string $sourceLocal;

    protected function setUp(): void
    {
        parent::setUp();

        $this->loadFixtures([
            OrganizationFixtures::class,
            TestUserFixtures::class,
            TestEventFixtures::class,
        ]);

        $this->imageDir = self::getContainer()->getParameter('kernel.project_dir').'/public/images/';
        $this->filePrefix = 'duplicate-test-'.bin2hex(random_bytes(4));
        $this->sourceLocal = 'uploads/'.$this->filePrefix.'.png';
        @mkdir($this->imageDir.'uploads', 0o777, true);
        imagepng(imagecreatetruecolor(10, 10), $this->imageDir.$this->sourceLocal);

        $em = $this->entityManager();
        $source = $this->findEventByTitle(self::SOURCE_TITLE);
        $partner = $em->getRepository(Organization::class)->findOneBy([]);
        $this->assertInstanceOf(Organization::class, $partner);
        $tag = new Tag()->setName('Duplicate test tag')->setSlug();
        $occurrence = new Occurrence()
            ->setStart(new \DateTimeImmutable('2027-01-01 10:00:00', new \DateTimeZone('UTC')))
            ->setEnd(new \DateTimeImmutable('2027-01-01 12:00:00', new \DateTimeZone('UTC')))
            ->setRoom('Room 1')
            ->setTicketPriceRange('100 kr.');
        $image = new Image()->setTitle('Source image')->setLocal($this->sourceLocal)->setSource('https://example.com/'.$this->sourceLocal);

        $source->setTicketUrl('https://example.com/tickets')
            ->addTag($tag)
            ->addPartner($partner)
            ->addOccurrence($occurrence)
            ->setImage($image);
        $em->persist($tag);
        $em->persist($image);
        $em->flush();
        $this->sourceId = (int) $source->getId();
        $em->clear();
    }

    protected function tearDown(): void
    {
        foreach (glob($this->imageDir.'uploads/*') ?: [] as $file) {
            if (str_contains($file, $this->filePrefix) || str_contains($file, 'duplicate-replacement')) {
                @unlink($file);
            }
        }

        parent::tearDown();
    }

    /**
     * The form shows the copied fields, but nothing is saved and no file is copied.
     */
    public function testNewFormShowsCopy(): void
    {
        $this->loginAs(TestUserFixtures::EDITOR_EMAIL);
        $eventCount = $this->entityManager()->getRepository(Event::class)->count([]);
        $files = $this->uploadedFiles();

        $crawler = $this->requestCopy($this->sourceId);

        $this->assertResponseIsSuccessful();
        $this->assertSame(self::COPY_TITLE, $crawler->filter('input[name="Event[title]"]')->attr('value'));
        $this->assertSame('Lorem ipsum', $crawler->filter('textarea[name="Event[excerpt]"]')->text());
        $this->assertSame('https://example.com/tickets', $crawler->filter('input[name="Event[ticketUrl]"]')->attr('value'));
        $this->assertSame('Room 1', $crawler->filter('input[name="Event[occurrences][0][room]"]')->attr('value'));
        $this->assertSame('Source image', $crawler->filter('input[name="Event[image][title]"]')->attr('value'));
        $this->assertStringContainsString($this->filePrefix.'.png', (string) $this->client->getResponse()->getContent());
        $this->assertCount(1, $crawler->filter('select[name="Event[tags][]"] option[selected]'));

        $this->assertSame($eventCount, $this->entityManager()->getRepository(Event::class)->count([]));
        $this->assertSame($files, $this->uploadedFiles());
    }

    /**
     * A submit saves a second event with its own occurrences and its own image file. The source does not change.
     */
    public function testSubmitCreatesIndependentCopy(): void
    {
        $this->loginAs(TestUserFixtures::EDITOR_EMAIL);

        $crawler = $this->requestCopy($this->sourceId);
        $this->client->submit($crawler->filter('form[name="Event"]')->form());
        $this->assertResponseRedirects();

        $source = $this->findEventByTitle(self::SOURCE_TITLE);
        $copy = $this->findEventByTitle(self::COPY_TITLE);
        $this->assertNotSame($source->getId(), $copy->getId());
        $this->assertSame($source->getOrganization()?->getId(), $copy->getOrganization()?->getId());
        $this->assertSame('Lorem ipsum', $copy->getExcerpt());
        $this->assertSame('https://example.com/tickets', $copy->getTicketUrl());
        $this->assertCount(1, $copy->getTags());
        $this->assertCount(1, $copy->getPartners());
        $this->assertNull($copy->getFeed());

        $this->assertCount(1, $copy->getOccurrences());
        $sourceOccurrence = $source->getOccurrences()->first();
        $copyOccurrence = $copy->getOccurrences()->first();
        $this->assertInstanceOf(Occurrence::class, $sourceOccurrence);
        $this->assertInstanceOf(Occurrence::class, $copyOccurrence);
        $this->assertNotSame($sourceOccurrence->getId(), $copyOccurrence->getId());
        $this->assertSame('Room 1', $copyOccurrence->getRoom());
        $this->assertEquals($sourceOccurrence->getStart(), $copyOccurrence->getStart());

        $copyImage = $copy->getImage();
        $this->assertInstanceOf(Image::class, $copyImage);
        $this->assertNotSame($source->getImage()?->getId(), $copyImage->getId());
        $this->assertSame($this->sourceLocal, $source->getImage()?->getLocal());
        $this->assertNotSame($this->sourceLocal, $copyImage->getLocal());
        $this->assertFileExists($this->imageDir.$copyImage->getLocal());
        $this->assertStringEndsWith('/images/'.$copyImage->getLocal(), (string) $copyImage->getSource());

        // A new image on the saved copy deletes the file of the copy only.
        $copyLocal = (string) $copyImage->getLocal();
        $crawler = $this->client->request(Request::METHOD_GET, $this->adminUrl(EventCrudController::class, Action::EDIT, ['entityId' => $copy->getId()]));
        $form = $crawler->filter('form[name="Event"]')->form();
        $form['Event[image][local][file]']->upload($this->replacementFile());
        $this->client->submit($form);
        $this->assertResponseRedirects();

        $this->assertFileDoesNotExist($this->imageDir.$copyLocal);
        $this->assertFileExists($this->imageDir.$this->sourceLocal);
        $this->assertSame(self::SOURCE_TITLE, $this->findEventByTitle(self::SOURCE_TITLE)->getTitle());
    }

    /**
     * A new image in the copy form, before the copy is saved, does not delete the file of the source event.
     */
    public function testNewImageInCopyFormKeepsSourceFile(): void
    {
        $this->loginAs(TestUserFixtures::EDITOR_EMAIL);

        $crawler = $this->requestCopy($this->sourceId);
        $form = $crawler->filter('form[name="Event"]')->form();
        $form['Event[image][local][file]']->upload($this->replacementFile());
        $this->client->submit($form);
        $this->assertResponseRedirects();

        $this->assertFileExists($this->imageDir.$this->sourceLocal);
        $this->assertSame($this->sourceLocal, $this->findEventByTitle(self::SOURCE_TITLE)->getImage()?->getLocal());
        $copyLocal = $this->findEventByTitle(self::COPY_TITLE)->getImage()?->getLocal();
        $this->assertNotSame($this->sourceLocal, $copyLocal);
        $this->assertFileExists($this->imageDir.$copyLocal);
    }

    /**
     * Editors and organization editors of the organization see the action. It is not shown for events of other
     * organizations or for feed events.
     */
    public function testActionVisibility(): void
    {
        $orgBEvent = $this->findEventByTitle('Org B Event 1');
        $feedEvent = $this->findEventByTitle('Org A Event 2');
        $feed = new Feed()->setName('Duplicate test feed')->setConfiguration([])->setEnabled(false);
        $feedEvent->setFeed($feed);
        $this->entityManager()->persist($feed);
        $this->entityManager()->flush();

        $this->loginAs(TestUserFixtures::EDITOR_EMAIL);
        $this->assertSame(1, $this->duplicateLinkCount($this->sourceId));
        $this->assertSame(1, $this->duplicateLinkCount((int) $orgBEvent->getId()));
        $this->assertSame(0, $this->duplicateLinkCount((int) $feedEvent->getId()));

        $this->loginAs(TestUserFixtures::ORG_EDITOR_A_EMAIL);
        $this->assertSame(1, $this->duplicateLinkCount($this->sourceId));
        $this->assertSame(0, $this->duplicateLinkCount((int) $orgBEvent->getId()));
        $this->assertSame(0, $this->duplicateLinkCount((int) $feedEvent->getId()));

        // A feed event is not copied, also when the URL is used directly.
        $crawler = $this->requestCopy((int) $feedEvent->getId());
        $this->assertResponseIsSuccessful();
        $this->assertEmpty($crawler->filter('input[name="Event[title]"]')->attr('value'));
    }

    /**
     * An unknown id gives the usual empty form.
     */
    public function testUnknownIdGivesEmptyForm(): void
    {
        $this->loginAs(TestUserFixtures::EDITOR_EMAIL);

        $crawler = $this->requestCopy(999999);

        $this->assertResponseIsSuccessful();
        $this->assertEmpty($crawler->filter('input[name="Event[title]"]')->attr('value'));
    }

    private function requestCopy(int $id): Crawler
    {
        return $this->client->request(Request::METHOD_GET, $this->adminUrl(EventCrudController::class, Action::NEW, ['duplicate' => $id]));
    }

    private function duplicateLinkCount(int $id): int
    {
        $crawler = $this->client->request(Request::METHOD_GET, $this->adminUrl(EventCrudController::class, Action::DETAIL, ['entityId' => $id]));
        $this->assertResponseIsSuccessful();

        return $crawler->filter(sprintf('a[href*="duplicate=%d"]', $id))->count();
    }

    private function replacementFile(): string
    {
        $path = sys_get_temp_dir().'/duplicate-replacement.png';
        imagepng(imagecreatetruecolor(10, 10), $path);

        return $path;
    }

    /**
     * @return list<string>
     */
    private function uploadedFiles(): array
    {
        return glob($this->imageDir.'uploads/*') ?: [];
    }

    private function findEventByTitle(string $title): Event
    {
        $this->entityManager()->clear();
        $event = $this->entityManager()->getRepository(Event::class)->findOneBy(['title' => $title]);
        $this->assertInstanceOf(Event::class, $event, sprintf('Event "%s" not found', $title));

        return $event;
    }

    private function entityManager(): EntityManagerInterface
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $this->assertInstanceOf(EntityManagerInterface::class, $em);

        return $em;
    }
}
