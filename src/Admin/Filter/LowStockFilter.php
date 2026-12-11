<?php

declare(strict_types=1);

namespace App\Admin\Filter;

use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Filter\FilterInterface;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\FieldDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\FilterDataDto;
use EasyCorp\Bundle\EasyAdminBundle\Filter\FilterTrait;
use EasyCorp\Bundle\EasyAdminBundle\Form\Filter\Type\BooleanFilterType;

/**
 * Filtre « Stock faible » : produits dont le stock a atteint leur seuil d'alerte (seuil défini seulement).
 */
final class LowStockFilter implements FilterInterface
{
    use FilterTrait;

    public static function new(string $label = 'Stock faible'): self
    {
        return (new self())
            ->setFilterFqcn(self::class)
            ->setProperty('lowStockThreshold')
            ->setLabel($label)
            ->setFormType(BooleanFilterType::class)
            ->setFormTypeOption('translation_domain', 'EasyAdminBundle');
    }

    public function apply(QueryBuilder $queryBuilder, FilterDataDto $filterDataDto, ?FieldDto $fieldDto, EntityDto $entityDto): void
    {
        $alias = $filterDataDto->getEntityAlias();
        $faible = $alias.'.lowStockThreshold IS NOT NULL AND '.$alias.'.stock <= '.$alias.'.lowStockThreshold';

        $queryBuilder->andWhere(true === $filterDataDto->getValue() ? '('.$faible.')' : 'NOT ('.$faible.')');
    }
}
