<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\ContactMessage;
use App\Form\ContactFormType;
use App\Mailer\ContactMailer;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

final class ContactController extends AbstractController
{
    public function __construct(
        private readonly ContactMailer $mailer,
        #[Autowire(service: 'limiter.contact_form')] private readonly RateLimiterFactoryInterface $contactFormLimiter,
    ) {
    }

    #[Route('/contact', name: 'app_contact', methods: ['GET', 'POST'])]
    public function index(Request $request): Response
    {
        $form = $this->createForm(ContactFormType::class);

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
                // Pot de miel rempli : succès simulé, rien n'est envoyé.
                if ('' !== trim((string) $form->get('website')->getData())) {
                    $this->addFlash('success', 'Merci, votre message a bien été transmis.');

                    return $this->redirectToRoute('app_contact');
                }

                if ($form->isValid()) {
                    /** @var array<string, mixed> $data */
                    $data = $form->getData();

                    if ($this->mailer->send(ContactMessage::fromFormData($data))) {
                        $this->addFlash('success', 'Merci, votre message a bien été transmis. Nous vous répondrons dans les meilleurs délais.');

                        return $this->redirectToRoute('app_contact');
                    }

                    $this->addFlash('error', "Votre message n'a pas pu être envoyé. Veuillez réessayer plus tard.");
                }
            }
        }

        return $this->render('contact/index.html.twig', [
            'form' => $form,
            'limited' => false,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
