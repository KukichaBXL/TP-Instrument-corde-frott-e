<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\ContactMessage;
use App\Entity\User;
use App\Form\ContactFormType;
use App\Service\ContactRequestHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

final class ContactController extends AbstractController
{
    public function __construct(
        private readonly ContactRequestHandler $handler,
        #[Autowire(service: 'limiter.contact_form')] private readonly RateLimiterFactoryInterface $contactFormLimiter,
    ) {
    }

    #[Route('/contact', name: 'app_contact', methods: ['GET', 'POST'])]
    public function index(Request $request): Response
    {
        $user = $this->getUser();
        $customer = $user instanceof User ? $user : null;

        // Utilisateur connecté : nom et email préremplis (modifiables).
        $form = $this->createForm(ContactFormType::class, null === $customer ? null : [
            'name' => $customer->getFullName() ?? '',
            'email' => $customer->getEmail(),
        ]);

        if ($request->isMethod('POST')) {
            // Consommé à chaque soumission, valide ou non, avant tout traitement.
            if (!$this->contactFormLimiter->create($request->getClientIp() ?? 'inconnue')->consume()->isAccepted()) {
                return $this->render('contact/index.html.twig', [
                    'form' => $form,
                    'limited' => true,
                ], new Response(status: Response::HTTP_TOO_MANY_REQUESTS));
            }

            $form->handleRequest($request);

            if ($form->isSubmitted()) {
                // Pot de miel rempli : succès simulé, rien n'est stocké ni envoyé.
                if ('' !== trim((string) $form->get('website')->getData())) {
                    $this->addFlash('success', 'flash.contact.sent');

                    return $this->redirectToRoute('app_contact');
                }

                if ($form->isValid()) {
                    /** @var array<string, mixed> $data */
                    $data = $form->getData();

                    // Le message est enregistré avant l'email : un échec SMTP reste un succès pour le visiteur.
                    $this->handler->submit(ContactMessage::fromFormData($data), $customer);
                    $this->addFlash('success', 'flash.contact.sent_reply');

                    return $this->redirectToRoute('app_contact');
                }
            }
        }

        return $this->render('contact/index.html.twig', [
            'form' => $form,
            'limited' => false,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
