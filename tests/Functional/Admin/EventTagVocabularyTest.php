<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Controller\Admin\EventCrudController;
use App\DataFixtures\OrganizationFixtures;
use App\Entity\Event;
use App\Tests\Fixtures\TestTagFixtures;
use App\Tests\Fixtures\TestUserFixtures;
use App\Tests\Functional\AbstractAdminTestCase;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;

/**
 * The EDITOR_TAG_VOCABULARY env variable limits the tag choice in the event form to one vocabulary.
 */
final class EventTagVocabularyTest extends AbstractAdminTestCase
{
    private const string ENV = 'EDITOR_TAG_VOCABULARY';

    private string|false|null $originalEnv = null;
    private string|false|null $originalServer = null;

    protected function setUp(): void
    {
        $this->originalEnv = $_ENV[self::ENV] ?? false;
        $this->originalServer = $_SERVER[self::ENV] ?? false;
        $this->setVocabulary(TestTagFixtures::VOCABULARY);

        parent::setUp();

        $this->loadFixtures([
            OrganizationFixtures::class,
            TestUserFixtures::class,
            TestTagFixtures::class,
        ]);
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        if (false === $this->originalEnv) {
            unset($_ENV[self::ENV]);
        } else {
            $_ENV[self::ENV] = $this->originalEnv;
        }
        if (false === $this->originalServer) {
            unset($_SERVER[self::ENV]);
        } else {
            $_SERVER[self::ENV] = $this->originalServer;
        }
    }

    public function testFormOffersOnlyVocabularyTags(): void
    {
        $crawler = $this->requestEditForm();

        $this->assertSame([TestTagFixtures::TAG_IN_A, TestTagFixtures::TAG_IN_B], $this->tagOptions($crawler));
    }

    public function testGetOfFormChangesNoTags(): void
    {
        $this->requestEditForm();

        $this->assertSame([TestTagFixtures::TAG_OUT, TestTagFixtures::TAG_IN_A], $this->storedTagNames());
    }

    public function testSubmitKeepsTagInsideAndRemovesTagOutside(): void
    {
        $crawler = $this->requestEditForm();
        $this->client->submit($crawler->filter('form[name="Event"]')->form());

        $this->assertResponseRedirects();
        $this->assertSame([TestTagFixtures::TAG_IN_A], $this->storedTagNames());
    }

    public function testEmptyVariableOffersAllTagsAndRemovesNoTag(): void
    {
        $this->setVocabulary('');
        $this->rebootClient();

        $crawler = $this->requestEditForm();
        $this->assertSame(
            [TestTagFixtures::TAG_OUT, TestTagFixtures::TAG_IN_A, TestTagFixtures::TAG_IN_B],
            $this->tagOptions($crawler),
        );

        $this->client->submit($crawler->filter('form[name="Event"]')->form());

        $this->assertResponseRedirects();
        $this->assertSame([TestTagFixtures::TAG_OUT, TestTagFixtures::TAG_IN_A], $this->storedTagNames());
    }

    public function testUnknownSlugGivesError(): void
    {
        $this->setVocabulary('does-not-exist');
        $this->rebootClient();
        $this->client->catchExceptions(false);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('does-not-exist');

        $this->requestEditForm();
    }

    private function setVocabulary(string $slug): void
    {
        $_ENV[self::ENV] = $slug;
        $_SERVER[self::ENV] = $slug;
    }

    private function rebootClient(): void
    {
        self::ensureKernelShutdown();
        $this->client = self::createClient();
    }

    private function requestEditForm(): Crawler
    {
        $this->loginAs(TestUserFixtures::ADMIN_EMAIL);
        $crawler = $this->client->request(Request::METHOD_GET, $this->adminUrl(EventCrudController::class, Action::EDIT, ['entityId' => $this->findEvent()->getId()]));
        $this->assertResponseIsSuccessful();

        return $crawler;
    }

    /**
     * @return list<string>
     */
    private function tagOptions(Crawler $crawler): array
    {
        $names = $crawler->filter('select[name="Event[tags][]"] option')->each(static fn (Crawler $option): string => trim($option->text()));
        sort($names);

        return $names;
    }

    /**
     * @return list<string>
     */
    private function storedTagNames(): array
    {
        self::getContainer()->get('doctrine')->getManager()->clear();
        $names = array_map(static fn (\App\Entity\Tag $tag): string => (string) $tag->getName(), $this->findEvent()->getTags()->toArray());
        sort($names);

        return $names;
    }

    private function findEvent(): Event
    {
        $event = self::getContainer()->get('doctrine')->getManager()->getRepository(Event::class)->findOneBy(['title' => TestTagFixtures::EVENT_TITLE]);
        $this->assertInstanceOf(Event::class, $event);

        return $event;
    }
}
