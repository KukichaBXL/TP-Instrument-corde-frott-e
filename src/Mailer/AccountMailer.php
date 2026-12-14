<?php

declare(strict_types=1);

namespace App\Mailer;

use App\Entity\User;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use SymfonyCasts\Bundle\ResetPassword\Model\ResetPasswordToken;
use SymfonyCasts\Bundle\VerifyEmail\Model\VerifyEmailSignatureComponents;

/**
 * Emails de notification du compte client. Un échec d'envoi n'interrompt jamais l'action déjà enregistrée.
 */
final class AccountMailer
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly LoggerInterface $logger,
        #[Autowire('%app.mailer_from%')] private readonly string $from,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function sendPasswordChanged(User $user): void
    {
        $this->send(
            $user,
            $user->getEmail(),
            'email.password_changed.subject',
            'emails/account/password_changed',
            'password_changed',
        );
    }

    public function sendPasswordReset(User $user, ResetPasswordToken $token): void
    {
        $this->send(
            $user,
            $user->getEmail(),
            'email.reset_password.subject',
            'emails/account/reset_password',
            'reset_password',
            ['resetToken' => $token],
        );
    }

    /** Lien de confirmation envoyé à l'adresse d'inscription. */
    public function sendEmailVerification(User $user, VerifyEmailSignatureComponents $signature): void
    {
        $this->send(
            $user,
            $user->getEmail(),
            'email.verify_email.subject',
            'emails/account/verify_email',
            'verify_email',
            ['signature' => $signature],
        );
    }

    /** Lien de confirmation envoyé à la nouvelle adresse (changement d'e-mail). */
    public function sendEmailChangeConfirmation(User $user, string $newEmail, VerifyEmailSignatureComponents $signature): void
    {
        $this->send(
            $user,
            $newEmail,
            'email.email_change_confirmation.subject',
            'emails/account/email_change_confirmation',
            'email_change_confirmation',
            ['signature' => $signature, 'newEmail' => $newEmail],
        );
    }

    /** Notification envoyée à l'ancienne adresse une fois le changement confirmé. */
    public function sendEmailChanged(User $user, string $oldEmail): void
    {
        $this->send(
            $user,
            $oldEmail,
            'email.email_changed.subject',
            'emails/account/email_changed',
            'email_changed',
            ['newEmail' => $user->getEmail()],
        );
    }

    /**
     * @param array<string, mixed> $context
     */
    private function send(User $user, string $to, string $subjectKey, string $template, string $type, array $context = []): void
    {
        try {
            $email = (new TemplatedEmail())
                ->from($this->from)
                ->to($to)
                ->locale($user->getLocale())
                ->subject($this->translator->trans($subjectKey, [], null, $user->getLocale()))
                ->htmlTemplate($template.'.html.twig')
                ->textTemplate($template.'.txt.twig')
                ->context(['user' => $user, ...$context]);

            $this->mailer->send($email);
        } catch (\Throwable $exception) {
            // Ni message d'exception ni adresse dans les journaux (ADR 0005).
            $this->logger->error('Échec d\'envoi de l\'email de compte « {type} » à l\'utilisateur {user}.', [
                'type' => $type,
                'user' => (string) $user->getId(),
                'exception_class' => $exception::class,
            ]);
        }
    }
}
