<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Service\Account\EmailVerifier;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use SymfonyCasts\Bundle\VerifyEmail\Exception\VerifyEmailExceptionInterface;

/**
 * Vérification de l'adresse e-mail à l'inscription : confirmation par lien signé et renvoi du lien.
 */
final class EmailVerificationController extends AbstractController
{
    /** Valeurs acceptées pour `retour` (liste blanche, jamais une URL). */
    private const array RETOURS = ['commande' => 'app_checkout'];

    public function __construct(
        private readonly EmailVerifier $verifier,
        #[Autowire(service: 'limiter.email_verification_resend')] private readonly RateLimiterFactoryInterface $resendLimiter,
    ) {
    }

    /** Lien reçu par email : utilisable connecté ou non (la signature est liée au compte et à son adresse). */
    #[Route('/verification-email/confirmer', name: 'app_verify_email', methods: ['GET'])]
    public function verify(Request $request): Response
    {
        try {
            $user = $this->verifier->confirm($request);
        } catch (VerifyEmailExceptionInterface) {
            $user = null;
        }

        if (null === $user) {
            $this->addFlash('danger', 'flash.verify.invalid');
        } else {
            $this->addFlash('success', 'flash.verify.done');
        }

        return $this->redirectToRoute(null !== $this->getUser() ? 'app_account' : 'app_login');
    }

    #[Route('/verification-email/renvoyer', name: 'app_verify_email_resend', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function resend(Request $request, #[CurrentUser] User $user): Response
    {
        if (!$this->isCsrfTokenValid('verify_email_resend', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $retour = $request->request->getString('retour');
        $route = self::RETOURS[$retour] ?? 'app_account';

        if ($user->isVerified()) {
            $this->addFlash('info', 'flash.verify.already');
        } elseif (!$this->resendLimiter->create((string) $user->getId())->consume()->isAccepted()) {
            $this->addFlash('warning', 'flash.verify.too_many');
        } else {
            $this->verifier->sendVerification($user);
            $this->addFlash('success', 'flash.verify.resent');
        }

        return $this->redirectToRoute($route);
    }
}
