<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Form\ChangePasswordFormType;
use App\Form\ResetPasswordRequestFormType;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;
use SymfonyCasts\Bundle\ResetPassword\Controller\ResetPasswordControllerTrait;
use SymfonyCasts\Bundle\ResetPassword\Exception\ResetPasswordExceptionInterface;
use SymfonyCasts\Bundle\ResetPassword\ResetPasswordHelperInterface;

#[Route('/admin/reset-password')]
class ResetPasswordController extends AbstractController
{
    use ResetPasswordControllerTrait;

    public function __construct(
        private readonly ResetPasswordHelperInterface $resetPasswordHelper,
        private readonly UserRepository $userRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly MailerInterface $mailer,
        private readonly TranslatorInterface $translator,
        private readonly UserPasswordHasherInterface $userPasswordHasher,
        private readonly string $siteSendFromEmail,
        private readonly string $siteReplyToEmail,
        private readonly string $siteName,
    ) {
    }

    #[Route('', name: 'app_forgot_password_request')]
    public function request(Request $request): Response
    {
        $form = $this->createForm(ResetPasswordRequestFormType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->sendResetEmail((string) $form->get('email')->getData());

            // Always show the same page, so that the page does not tell if the address exists.
            return $this->redirectToRoute('app_check_email');
        }

        return $this->render('app/reset_password/request.html.twig', [
            'requestForm' => $form,
            'page_title' => new TranslatableMessage('reset_password.page.request'),
        ]);
    }

    #[Route('/check-email', name: 'app_check_email')]
    public function checkEmail(): Response
    {
        return $this->render('app/reset_password/check_email.html.twig', [
            'page_title' => new TranslatableMessage('reset_password.page.check_email'),
            // A fake token gives the expiry message from the configured lifetime.
            'resetToken' => $this->resetPasswordHelper->generateFakeResetToken(),
        ]);
    }

    #[Route('/reset/{token}', name: 'app_reset_password')]
    public function reset(Request $request, ?string $token = null): Response
    {
        if (null !== $token) {
            // Keep the token in the session and remove it from the URL.
            $this->storeTokenInSession($token);

            return $this->redirectToRoute('app_reset_password');
        }

        $token = $this->getTokenFromSession() ?? '';

        try {
            $user = $this->resetPasswordHelper->validateTokenAndFetchUser($token);
        } catch (ResetPasswordExceptionInterface $e) {
            $this->addFlash('danger', sprintf(
                '%s - %s',
                $this->translator->trans(ResetPasswordExceptionInterface::MESSAGE_PROBLEM_VALIDATE, [], 'ResetPasswordBundle'),
                $this->translator->trans($e->getReason(), [], 'ResetPasswordBundle')
            ));

            return $this->redirectToRoute('app_forgot_password_request');
        }

        assert($user instanceof User);

        $form = $this->createForm(ChangePasswordFormType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // A token works one time only.
            $this->resetPasswordHelper->removeResetRequest($token);

            $user->setPassword($this->userPasswordHasher->hashPassword($user, (string) $form->get('plainPassword')->getData()));
            $this->entityManager->flush();

            $this->cleanSessionAfterReset();

            // Do not log the user in: the login rules (enabled, terms, verified email) stay in force.
            $this->addFlash('success', new TranslatableMessage('reset_password.page.success'));

            return $this->redirectToRoute('app_admin_login');
        }

        return $this->render('app/reset_password/reset.html.twig', [
            'resetForm' => $form,
            'page_title' => new TranslatableMessage('reset_password.page.reset'),
        ]);
    }

    private function sendResetEmail(string $email): void
    {
        $user = $this->userRepository->findOneBy(['mail' => $email]);

        if (null === $user || !$user->isEnabled() || $user->isDeleted()) {
            return;
        }

        try {
            $resetToken = $this->resetPasswordHelper->generateResetToken($user);
        } catch (ResetPasswordExceptionInterface) {
            // Throttled. Do not tell the user, to not show that the address exists.
            return;
        }

        $this->mailer->send(
            new TemplatedEmail()
                ->from(new Address($this->siteSendFromEmail, $this->siteName))
                ->replyTo(new Address($this->siteReplyToEmail, $this->siteName))
                ->to($user->getMail())
                ->subject($this->translator->trans('reset_password.email.subject', [], 'messages'))
                ->htmlTemplate('app/reset_password/email.html.twig')
                ->context([
                    'resetUrl' => $this->generateUrl('app_reset_password', ['token' => $resetToken->getToken()], UrlGeneratorInterface::ABSOLUTE_URL),
                    'resetToken' => $resetToken,
                ])
        );
    }
}
