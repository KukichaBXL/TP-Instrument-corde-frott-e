<?php

declare(strict_types=1);

namespace App\Service\Account;

use App\Entity\User;
use App\Mailer\AccountMailer;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Uid\Uuid;
use SymfonyCasts\Bundle\VerifyEmail\Exception\VerifyEmailExceptionInterface;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface;

/**
 * Vérification de l'adresse e-mail d'un compte (inscription) par lien signé. Le lien est lié à l'identifiant
 * et à l'adresse courante : un changement d'adresse le rend caduc.
 */
final class EmailVerifier
{
    public function __construct(
        private readonly VerifyEmailHelperInterface $helper,
        private readonly AccountMailer $mailer,
        private readonly UserRepository $users,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Envoie le lien de confirmation (à appeler après l'enregistrement du compte).
     */
    public function sendVerification(User $user): void
    {
        $id = (string) $user->getId();
        $signature = $this->helper->generateSignature('app_verify_email', $id, $user->getEmail(), ['id' => $id]);

        $this->mailer->sendEmailVerification($user, $signature);
    }

    /**
     * Valide le lien reçu et marque le compte comme vérifié.
     *
     * @return User|null le compte vérifié, ou `null` si l'identifiant du lien ne correspond à aucun compte
     *
     * @throws VerifyEmailExceptionInterface signature invalide, expirée ou ne correspondant plus à l'adresse
     */
    public function confirm(Request $request): ?User
    {
        $id = $request->query->getString('id');
        if (!Uuid::isValid($id)) {
            return null;
        }

        $user = $this->users->find(Uuid::fromString($id));
        if (!$user instanceof User) {
            return null;
        }

        $this->helper->validateEmailConfirmationFromRequest($request, (string) $user->getId(), $user->getEmail());

        if (!$user->isVerified()) {
            $user->setVerified(true);
            $this->entityManager->flush();
        }

        return $user;
    }
}
