<?php

declare(strict_types=1);

namespace App\Tests\Functional\Auth;

use App\DataFixtures\OrganizationFixtures;
use App\Tests\Fixtures\TestUserFixtures;
use App\Tests\Functional\AbstractAdminTestCase;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\HttpFoundation\Request;

final class ResetPasswordTest extends AbstractAdminTestCase
{
    private const string NEW_PASSWORD = 'new-secret-password';

    protected function setUp(): void
    {
        parent::setUp();

        $this->loadFixtures([
            OrganizationFixtures::class,
            TestUserFixtures::class,
        ]);
    }

    /**
     * Verifies the login page links to the reset password page.
     */
    public function testLoginPageShowsResetLink(): void
    {
        $this->client->request(Request::METHOD_GET, '/admin/login');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('a[href="/admin/reset-password"]');
    }

    /**
     * Verifies the reset pages open without login.
     */
    #[DataProvider('publicPathProvider')]
    public function testPagesArePublic(string $path): void
    {
        $this->client->request(Request::METHOD_GET, $path);

        $this->assertResponseIsSuccessful();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function publicPathProvider(): iterable
    {
        yield 'request' => ['/admin/reset-password'];
        yield 'check email' => ['/admin/reset-password/check-email'];
    }

    /**
     * Verifies the reset link page opens without login and does not redirect to the login page.
     */
    public function testResetLinkIsPublic(): void
    {
        $this->client->request(Request::METHOD_GET, '/admin/reset-password/reset/some-token');

        $this->assertResponseRedirects('/admin/reset-password/reset');
    }

    /**
     * Verifies a known address queues one email with a reset link.
     */
    public function testKnownAddressQueuesEmail(): void
    {
        $this->requestReset(TestUserFixtures::EDITOR_EMAIL);

        $this->assertResponseRedirects('/admin/reset-password/check-email');
        $this->assertQueuedEmailCount(1);
        $this->assertEmailAddressContains($this->getMailerMessage(), 'To', TestUserFixtures::EDITOR_EMAIL);
        $this->assertStringContainsString('/admin/reset-password/reset/', $this->resetUrl());
    }

    /**
     * Verifies unknown, disabled and deleted users get the same answer and no email.
     */
    #[DataProvider('noEmailProvider')]
    public function testNoEmailWithoutActiveUser(string $email, ?string $state): void
    {
        if (null !== $state) {
            $user = $this->findUser($email);
            'disabled' === $state ? $user->setEnabled(false) : $user->setDeletedAt(\Carbon\Carbon::now());
            self::getContainer()->get(EntityManagerInterface::class)->flush();
        }

        $this->requestReset($email);

        $this->assertResponseRedirects('/admin/reset-password/check-email');
        $this->assertQueuedEmailCount(0);
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function noEmailProvider(): iterable
    {
        yield 'unknown' => ['nobody@example.com', null];
        yield 'disabled' => [TestUserFixtures::EDITOR_EMAIL, 'disabled'];
        yield 'deleted' => [TestUserFixtures::EDITOR_EMAIL, 'deleted'];
    }

    /**
     * Verifies the full flow: the link sets a new password, the new password logs in, the old one fails,
     * and the link works one time only.
     */
    public function testResetChangesPasswordOneTimeOnly(): void
    {
        $this->requestReset(TestUserFixtures::EDITOR_EMAIL);
        $resetPath = (string) parse_url($this->resetUrl(), PHP_URL_PATH);

        $this->client->request(Request::METHOD_GET, $resetPath);
        $crawler = $this->client->followRedirect();
        $this->assertResponseIsSuccessful();

        $this->client->submit($crawler->selectButton('Gem adgangskode')->form(), [
            'change_password_form[plainPassword][first]' => self::NEW_PASSWORD,
            'change_password_form[plainPassword][second]' => self::NEW_PASSWORD,
        ]);
        $this->assertResponseRedirects('/admin/login');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('#flash-messages', 'Din adgangskode er ændret');

        // The old password fails.
        $this->submitLogin(TestUserFixtures::PASSWORD);
        $this->assertResponseRedirects();
        $this->assertStringContainsString('/admin/login', (string) $this->client->getResponse()->headers->get('Location'));

        // The new password works (the editor must then accept the terms).
        $this->submitLogin(self::NEW_PASSWORD);
        $this->assertResponseRedirects();
        $this->assertStringContainsString('/admin/accept-terms', (string) $this->client->getResponse()->headers->get('Location'));

        // The link works one time only.
        $this->client->request(Request::METHOD_GET, '/admin/logout');
        $this->client->request(Request::METHOD_GET, $resetPath);
        $this->client->followRedirect();
        $this->assertResponseRedirects('/admin/reset-password');
    }

    /**
     * Verifies an invalid token gives an error message and a redirect to the request page.
     */
    public function testInvalidTokenShowsError(): void
    {
        $this->client->request(Request::METHOD_GET, '/admin/reset-password/reset/invalid-token');
        $this->client->followRedirect();

        $this->assertResponseRedirects('/admin/reset-password');
        $this->client->followRedirect();
        $this->assertSelectorExists('#flash-messages');
    }

    private function requestReset(string $email): void
    {
        $crawler = $this->client->request(Request::METHOD_GET, '/admin/reset-password');
        $this->client->submit($crawler->selectButton('Send link')->form(), [
            'reset_password_request_form[email]' => $email,
        ]);
    }

    private function resetUrl(): string
    {
        $email = $this->getMailerMessage();
        $this->assertInstanceOf(TemplatedEmail::class, $email);
        // The email is rendered before it is queued, so read the link from the HTML body.
        $this->assertSame(1, preg_match('~href="([^"]*/admin/reset-password/reset/[^"]+)"~', (string) $email->getHtmlBody(), $matches));

        return $matches[1];
    }

    private function submitLogin(string $password): void
    {
        $crawler = $this->client->request(Request::METHOD_GET, '/admin/login');
        $this->client->submit($crawler->filter('form')->form(), [
            '_username' => TestUserFixtures::EDITOR_EMAIL,
            '_password' => $password,
        ]);
    }
}
