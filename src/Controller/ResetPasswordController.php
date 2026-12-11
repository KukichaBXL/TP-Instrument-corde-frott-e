<?php

declare(strict_types=1);

namespace App\Controller;

use App\Form\ForgotPasswordFormType;
use App\Form\ResetPasswordFormType;
use App\Service\Account\PasswordResetter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use SymfonyCasts\Bundle\ResetPassword\Exception\ResetPasswordExceptionInterface;

/**
 * Mot de passe oublié (ADR 0007 §5) : demande de lien, page « email envoyé », choix du nouveau mot de passe.
 */
final class ResetPasswordController extends AbstractController
{
    private const string SESSION_TOKEN = 'reset_password_token';

    public function __construct(
        private readonly PasswordResetter $resetter,
        #[Autowire(service: 'limiter.password_reset_request')] private readonly RateLimiterFactoryInterface $requestLimiter,
    ) {
    }

    #[Route('/mot-de-passe-oublie', name: 'app_forgot_password_request', methods: ['GET', 'POST'])]
    public function request(Request $request): Response
    {
        $form = $this->createForm(ForgotPasswordFormType::class);

        if ($request->isMethod('POST')) {
            // Consommé avant tout traitement, valide ou non.
            if (!$this->requestLimiter->create($request->getClientIp() ?? 'inconnue')->consume()->isAccepted()) {
                return $this->render('reset_password/request.html.twig', [
                    'form' => $form,
                    'limited' => true,
                ], new Response(status: Response::HTTP_TOO_MANY_REQUESTS));
            }

            $form->handleRequest($request);

            if ($form->isSubmitted() && $form->isValid()) {
                /** @var array{email: string} $data */
                $data = $form->getData();
                $this->resetter->request($data['email']);

                // Même redirection que le compte existe ou non.
                return $this->redirectToRoute('app_check_email');
            }
        }

        return $this->render('reset_password/request.html.twig', [
            'form' => $form,
            'limited' => false,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/mot-de-passe-oublie/email-envoye', name: 'app_check_email', methods: ['GET'])]
    public function checkEmail(): Response
    {
        return $this->render('reset_password/check_email.html.twig');
    }

    /**
     * Le jeton de l'URL est rangé en session puis l'URL est rechargée sans lui : il ne fuit pas par le `Referer`.
     */
    #[Route('/reinitialiser-mot-de-passe/{token}', name: 'app_reset_password', methods: ['GET', 'POST'], defaults: ['token' => null])]
    public function reset(Request $request, ?string $token = null): Response
    {
        $session = $request->getSession();

        if (null !== $token) {
            $session->set(self::SESSION_TOKEN, $token);

            return $this->redirectToRoute('app_reset_password');
        }

        $stored = $session->get(self::SESSION_TOKEN);
        if (!\is_string($stored) || '' === $stored) {
            throw $this->createNotFoundException('Aucun jeton de réinitialisation.');
        }

        try {
            $user = $this->resetter->validate($stored);
        } catch (ResetPasswordExceptionInterface) {
            $session->remove(self::SESSION_TOKEN);
            $this->addFlash('danger', 'Ce lien de réinitialisation est invalide ou a expiré. Veuillez en demander un nouveau.');

            return $this->redirectToRoute('app_forgot_password_request');
        }

        $form = $this->createForm(ResetPasswordFormType::class)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{newPassword: string} $data */
            $data = $form->getData();
            $this->resetter->reset($user, $data['newPassword']);
            $session->remove(self::SESSION_TOKEN);

            $this->addFlash('success', 'Votre mot de passe a été réinitialisé : vous pouvez vous connecter.');

            return $this->redirectToRoute('app_login');
        }

        return $this->render('reset_password/reset.html.twig', [
            'form' => $form,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
