<?php

declare(strict_types=1);

namespace App\Controller;

use App\Enum\InstrumentCategory;
use App\Repository\ProductRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    public function __construct(private readonly ProductRepository $products)
    {
    }

    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('home/index.html.twig', [
            'featured' => $this->products->findFeatured(4),
            'categories' => InstrumentCategory::cases(),
        ]);
    }
}
