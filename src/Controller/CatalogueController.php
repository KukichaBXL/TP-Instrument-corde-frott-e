<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\ProductListQuery;
use App\Entity\Product;
use App\Enum\InstrumentCategory;
use App\Repository\ProductRepository;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

final class CatalogueController extends AbstractController
{
    private const PER_PAGE = 9;

    public function __construct(private readonly ProductRepository $products)
    {
    }

    #[Route('/', name: 'app_home', methods: ['GET'])]
    #[Route('/catalogue', name: 'app_catalogue', methods: ['GET'])]
    public function index(#[MapQueryString] ProductListQuery $query = new ProductListQuery()): Response
    {
        $paginator = $this->products->findCatalogue($query->category, $query->page, self::PER_PAGE);

        return $this->render('catalogue/index.html.twig', [
            'products' => $paginator,
            'category' => $query->category,
            'categories' => InstrumentCategory::cases(),
            'page' => $query->page,
            'pages' => max(1, (int) ceil(\count($paginator) / self::PER_PAGE)),
        ]);
    }

    #[Route('/produit/{id}', name: 'app_product_show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function show(#[MapEntity(id: 'id')] Product $product): Response
    {
        return $this->render('catalogue/show.html.twig', ['product' => $product]);
    }
}
