<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\EmailChangeRequest;
use App\Dto\PasswordChangeRequest;
use App\Entity\User;
use App\Form\EmailChangeFormType;
use App\Form\PasswordChangeFormType;
use App\Service\Account\EmailChangeResult;
use App\Service\Account\EmailChangeService;
use App\Service\Account\PasswordChanger;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
final class AccountSecurityController extends AbstractController
{
    public function __construct(
        private readonly PasswordChanger $passwordChanger,
        private readonly EmailChangeService $emailChange,
        #[Autowire(service: 'limiter.account_credentials')] private readonly RateLimiterFactoryInterface $credentialsLimiter,
    ) {
    }

    #[Route('/mon-compte/email', name: 'app_account_email', methods: ['GET', 'POST'])]
    public function email(Request $request, #[CurrentUser] User $user): Response
    {
        $form = $this->createForm(EmailChangeFormType::class);

        if ($request->isMethod('POST')) {
            // Consommé à chaque soumission, valide ou non : le formulaire vérifie le mot de passe actuel.
            if (!$this->credentialsLimiter->create((string) $user->getId())->consume()->isAccepted()) {
                return $this->render('account/email.html.twig', [
                    'form' => $form,
                    'limited' => true,
                ], new Response(status: Response::HTTP_TOO_MANY_REQUESTS));
            }

            $form->handleRequest($request);

            if ($form->isSubmitted() && $form->isValid()) {
                /** @var array<string, mixed> $data */
                $data = $form->getData();
                $this->emailChange->request($user, EmailChangeRequest::fromFormData($data)->newEmail);
                // Message identique que l'adresse soit disponible ou non (anti-énumération).
                $this->addFlash('success', 'Si cette adresse est disponible, un lien de confirmation vient de lui être envoyé.');

                return $this->redirectToRoute('app_account_email');
            }
        }

        return $this->render('account/email.html.twig', [
            'form' => $form,
            'limited' => false,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    /** Lien signé reçu sur la nouvelle adresse : il faut être connecté au compte concerné. */
    #[Route('/mon-compte/email/confirmer', name: 'app_account_email_confirm', methods: ['GET'])]
    public function confirmEmail(Request $request, #[CurrentUser] User $user): Response
    {
        match ($this->emailChange->confirm($user, $request)) {
            EmailChangeResult::Confirmed => $this->addFlash('success', 'Votre adresse e-mail a été modifiée.'),
            EmailChangeResult::Taken => $this->addFlash('danger', 'Cette adresse e-mail est déjà utilisée par un autre compte : le changement n\'a pas été effectué.'),
            EmailChangeResult::Invalid => $this->addFlash('danger', 'Ce lien de confirmation est invalide, expiré ou déjà utilisé.'),
        };

        return $this->redirectToRoute('app_account');
    }

    #[Route('/mon-compte/mot-de-passe', name: 'app_account_password', methods: ['GET', 'POST'])]
    public function password(Request $request, #[CurrentUser] User $user): Response
    {
        $form = $this->createForm(PasswordChangeFormType::class);

        if ($request->isMethod('POST')) {
            // Consommé à chaque soumission, valide ou non : le formulaire vérifie le mot de passe actuel.
            if (!$this->credentialsLimiter->create((string) $user->getId())->consume()->isAccepted()) {
                return $this->render('account/password.html.twig', [
                    'form' => $form,
                    'limited' => true,
                ], new Response(status: Response::HTTP_TOO_MANY_REQUESTS));
            }

            $form->handleRequest($request);

            if ($form->isSubmitted() && $form->isValid()) {
                /** @var array<string, mixed> $data */
                $data = $form->getData();
                $this->passwordChanger->change($user, PasswordChangeRequest::fromFormData($data)->newPassword);
                $this->addFlash('success', 'Votre mot de passe a été modifié.');

                return $this->redirectToRoute('app_account');
            }
        }

        return $this->render('account/password.html.twig', [
            'form' => $form,
            'limited' => false,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
