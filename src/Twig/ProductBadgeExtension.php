<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\Product;
use App\Enum\InstrumentCategory;
use Twig\Attribute\AsTwigFunction;

/**
 * Pastilles affichées sur la photo d'un produit (carte et fiche) : au plus deux, par ordre de priorité.
 */
final class ProductBadgeExtension
{
    private const MAX = 2;

    /**
     * @return list<array{label: string, key: string, icon: string, tone: string}>
     */
    #[AsTwigFunction('product_badges')]
    public function badges(Product $product): array
    {
        $badges = [];

        if (0 === $product->getStock()) {
            $badges[] = ['label' => 'Vendu', 'key' => 'product.badge.sold', 'icon' => 'tabler:ban', 'tone' => 'sold'];
        } elseif (1 === $product->getStock() && InstrumentCategory::Accessory !== $product->getCategory()) {
            $badges[] = ['label' => 'Pièce unique', 'key' => 'product.badge.unique', 'icon' => 'tabler:sparkles', 'tone' => 'unique'];
        }
        if ($product->hasCertificate()) {
            $badges[] = ['label' => 'Certificat', 'key' => 'product.badge.certificate', 'icon' => 'tabler:certificate', 'tone' => 'neutral'];
        }
        if ($product->isFeatured()) {
            $badges[] = ['label' => 'Sélection', 'key' => 'product.badge.featured', 'icon' => 'tabler:award', 'tone' => 'neutral'];
        }

        return \array_slice($badges, 0, self::MAX);
    }
}
