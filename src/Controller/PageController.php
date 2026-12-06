<?php

declare(strict_types=1);

namespace App\Controller;

use App\Content\PhotoCredits;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Pages éditoriales statiques (contenu en Twig).
 */
final class PageController extends AbstractController
{
    public function __construct(private readonly PhotoCredits $photoCredits)
    {
    }

    #[Route('/la-maison', name: 'app_page_house', methods: ['GET'])]
    public function house(): Response
    {
        return $this->render('pages/maison.html.twig');
    }

    #[Route('/services', name: 'app_page_services', methods: ['GET'])]
    public function services(): Response
    {
        return $this->render('pages/services.html.twig');
    }

    #[Route('/credits-photographiques', name: 'app_page_credits', methods: ['GET'])]
    public function credits(): Response
    {
        return $this->render('pages/credits.html.twig', ['credits' => $this->photoCredits->all()]);
    }
}
