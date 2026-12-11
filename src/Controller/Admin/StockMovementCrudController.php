<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\StockMovement;
use App\Enum\StockMovementType;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\DateTimeFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Journal des mouvements de stock : lecture seule (ni création, ni édition, ni suppression).
 *
 * @extends AbstractCrudController<StockMovement>
 */
#[IsGranted('ROLE_ADMIN')]
class StockMovementCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return StockMovement::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('mouvement de stock')
            ->setEntityLabelInPlural('mouvements de stock')
            ->setSearchFields(['productName', 'comment'])
            ->setDefaultSort(['createdAt' => 'DESC', 'id' => 'DESC']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE);
    }

    public function configureFilters(Filters $filters): Filters
    {
        $types = [];
        foreach (StockMovementType::cases() as $type) {
            $types[$type->label()] = $type->value;
        }

        return $filters
            ->add(EntityFilter::new('product', 'Produit'))
            ->add(ChoiceFilter::new('type', 'Type')->setChoices($types))
            ->add(DateTimeFilter::new('createdAt', 'Date'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield DateTimeField::new('createdAt', 'Date');

        yield TextField::new('productName', 'Produit');

        yield AssociationField::new('product', 'Fiche produit')
            ->setCrudController(ProductCrudController::class)
            ->onlyOnDetail();

        yield ChoiceField::new('type', 'Type')
            ->setChoices(array_combine(
                array_map(static fn (StockMovementType $t): string => $t->label(), StockMovementType::cases()),
                StockMovementType::cases(),
            ));

        yield IntegerField::new('quantity', 'Variation')
            ->setTemplatePath('admin/field/stock_delta.html.twig');

        yield IntegerField::new('stockAfter', 'Stock après');

        yield TextField::new('reason', 'Motif')
            ->formatValue(static fn (mixed $value): string => $value?->label() ?? '')
            ->onlyOnDetail();

        yield TextField::new('comment', 'Commentaire')
            ->onlyOnDetail();

        yield TextField::new('relatedOrder', 'Commande')
            ->formatValue(static fn (mixed $value): string => null === $value ? '' : (string) $value->getId())
            ->onlyOnDetail();

        yield TextField::new('author.email', 'Auteur')
            ->onlyOnDetail();
    }
}
