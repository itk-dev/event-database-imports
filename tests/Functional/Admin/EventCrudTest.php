<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Controller\Admin\EventCrudController;
use App\DataFixtures\OrganizationFixtures;
use App\Entity\Event;
use App\Tests\Fixtures\TestEventFixtures;
use App\Tests\Fixtures\TestUserFixtures;
use App\Tests\Functional\AbstractAdminTestCase;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use PHPUnit\Framework\Attributes\DataProvider;

final class EventCrudTest extends AbstractAdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->loadFixtures([
            OrganizationFixtures::class,
            TestUserFixtures::class,
            TestEventFixtures::class,
        ]);
    }

    /**
     * Verifies the event index loads successfully for each authorized role.
     */
    #[DataProvider('authorizedRoleProvider')]
    public function testIndexLoadsForAuthorizedRole(string $email): void
    {
        $this->loginAs($email);
        $this->client->request(\Symfony\Component\HttpFoundation\Request::METHOD_GET, $this->adminUrl(EventCrudController::class));

        $this->assertResponseIsSuccessful();
    }

    /**
     * @return iterable<array{string}>
     */
    public static function authorizedRoleProvider(): iterable
    {
        yield 'super admin' => [TestUserFixtures::SUPER_ADMIN_EMAIL];
        yield 'admin' => [TestUserFixtures::ADMIN_EMAIL];
        yield 'editor' => [TestUserFixtures::EDITOR_EMAIL];
        yield 'org editor' => [TestUserFixtures::ORG_EDITOR_A_EMAIL];
    }

    /**
     * Verifies the detail page loads for an existing event.
     */
    public function testDetailLoadsOnExistingRow(): void
    {
        $this->loginAs(TestUserFixtures::EDITOR_EMAIL);
        $event = $this->findEventByTitle('Org A Event 1');

        $this->client->request(\Symfony\Component\HttpFoundation\Request::METHOD_GET, $this->adminUrl(EventCrudController::class, Action::DETAIL, ['entityId' => $event->getId()]));

        $this->assertResponseIsSuccessful();
    }

    /**
     * Verifies an editor can access the new event form.
     */
    public function testEditorCanAccessNewForm(): void
    {
        $this->loginAs(TestUserFixtures::EDITOR_EMAIL);
        $this->client->request(\Symfony\Component\HttpFoundation\Request::METHOD_GET, $this->adminUrl(EventCrudController::class, Action::NEW));

        $this->assertResponseIsSuccessful();
        // The image picker only offers the allowed image types.
        $this->assertSelectorExists('input[type="file"][accept="image/jpeg,image/png,image/webp"]');
    }

    /**
     * Verifies the new event form shows the create button for each role that can create events.
     *
     * A new event has no organization until the form is submitted, unless the user has exactly one organization.
     */
    #[DataProvider('createRoleProvider')]
    public function testNewFormShowsCreateButton(string $email): void
    {
        $this->loginAs($email);
        $this->client->request(\Symfony\Component\HttpFoundation\Request::METHOD_GET, $this->adminUrl(EventCrudController::class, Action::NEW));

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists(sprintf('button[name="ea[newForm][btn]"][value="%s"]', Action::SAVE_AND_RETURN));
    }

    /**
     * @return iterable<array{string}>
     */
    public static function createRoleProvider(): iterable
    {
        yield 'editor' => [TestUserFixtures::EDITOR_EMAIL];
        yield 'org editor with one organization' => [TestUserFixtures::ORG_EDITOR_A_EMAIL];
        yield 'org editor with two organizations' => [TestUserFixtures::ORG_EDITOR_AB_EMAIL];
    }

    /**
     * Verifies the event forms load the occurrence end prefill script and keep the end input required.
     */
    #[DataProvider('formActionProvider')]
    public function testFormLoadsOccurrenceEndPrefillScript(string $action): void
    {
        $this->loginAs(TestUserFixtures::EDITOR_EMAIL);
        $parameters = Action::EDIT === $action ? ['entityId' => $this->findEventByTitle('Org A Event 1')->getId()] : [];

        $crawler = $this->client->request(\Symfony\Component\HttpFoundation\Request::METHOD_GET, $this->adminUrl(EventCrudController::class, $action, $parameters));

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('script[src="/admin/scripts/occurrence-end-prefill.js"]');

        // New occurrence rows are rendered from the collection prototype.
        $prototype = $crawler->filter('[data-prototype*="Event[occurrences][__occurrencesname__][end]"]');
        $this->assertCount(1, $prototype);
        $this->assertMatchesRegularExpression(
            '/<input[^>]*name="Event\[occurrences\]\[__occurrencesname__\]\[end\]"[^>]*required="required"/',
            (string) $prototype->attr('data-prototype'),
        );
    }

    /**
     * @return iterable<array{string}>
     */
    public static function formActionProvider(): iterable
    {
        yield 'new' => [Action::NEW];
        yield 'edit' => [Action::EDIT];
    }

    /**
     * Verifies an org editor is denied access to edit another org's event.
     */
    public function testOrgEditorCannotEditOtherOrgEvent(): void
    {
        $this->loginAs(TestUserFixtures::ORG_EDITOR_A_EMAIL);
        $event = $this->findEventByTitle('Org B Event 1');

        $this->client->request(\Symfony\Component\HttpFoundation\Request::METHOD_GET, $this->adminUrl(EventCrudController::class, Action::EDIT, ['entityId' => $event->getId()]));

        $status = $this->client->getResponse()->getStatusCode();
        $this->assertContains($status, [302, 403], sprintf('Expected 302 or 403, got %d', $status));
    }

    private function findEventByTitle(string $title): Event
    {
        $repository = self::getContainer()->get('doctrine')->getManager()->getRepository(Event::class);
        $event = $repository->findOneBy(['title' => $title]);
        $this->assertInstanceOf(Event::class, $event, sprintf('Event "%s" not found', $title));

        return $event;
    }
}
