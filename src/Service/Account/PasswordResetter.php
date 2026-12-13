<?php

declare(strict_types=1);

namespace App\Service\Account;

use App\Entity\User;
use App\Mailer\AccountMailer;
use App\Repository\UserRepository;
use SymfonyCasts\Bundle\ResetPassword\Exception\ResetPasswordExceptionInterface;
use SymfonyCasts\Bundle\ResetPassword\ResetPasswordHelperInterface;

/**
 * Mot de passe oublié : demande de lien (sans révéler l'existence du compte) puis réinitialisation.
 */
final class PasswordResetter
{
    public function __construct(
        private readonly ResetPasswordHelperInterface $helper,
        private readonly UserRepository $users,
        private readonly AccountMailer $mailer,
        private readonly PasswordChanger $passwordChanger,
    ) {
    }

    /**
     * Envoie le lien si le compte existe et n'a pas déjà demandé un lien récemment ; ne signale jamais rien
     * à l'appelant, pour que la réponse HTTP soit identique dans tous les cas.
     */
    public function request(string $email): void
    {
        $user = $this->users->findOneBy(['email' => mb_strtolower(trim($email))]);

        if (!$user instanceof User) {
            // Même travail de génération qu'un vrai jeton, sans rien persister ni envoyer.
            $this->helper->generateFakeResetToken();

            return;
        }

        try {
            $token = $this->helper->generateResetToken($user);
        } catch (ResetPasswordExceptionInterface) {
            // Trop de demandes pour ce compte : silence, pour ne pas révéler le compte.
            return;
        }

        $this->mailer->sendPasswordReset($user, $token);
    }

    /**
     * @throws ResetPasswordExceptionInterface jeton invalide ou expiré
     */
    public function validate(string $token): User
    {
        $user = $this->helper->validateTokenAndFetchUser($token);
        \assert($user instanceof User);

        return $user;
    }

    /**
     * Applique le nouveau mot de passe (usage unique du jeton). Recevoir ce lien prouve la maîtrise de la boîte
     * mail : le compte est donc aussi marqué comme vérifié.
     */
    public function reset(User $user, #[\SensitiveParameter] string $newPlainPassword): void
    {
        $user->setVerified(true);
        // change() supprime toutes les demandes de l'utilisateur, jeton compris.
        $this->passwordChanger->change($user, $newPlainPassword);
    }
}
