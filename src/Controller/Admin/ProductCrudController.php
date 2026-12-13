<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Admin\Filter\LowStockFilter;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\InstrumentCategory;
use App\Form\StockAdjustmentFormType;
use App\Repository\StockMovementRepository;
use App\Service\Stock\StockAdjustmentOutcome;
use App\Service\Stock\StockManager;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\FormField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ImageField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Vich\UploaderBundle\Form\Type\VichImageType;

/** @extends AbstractCrudController<Product> */
#[IsGranted('ROLE_ADMIN')]
class ProductCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly StockManager $stockManager,
        private readonly StockMovementRepository $movements,
        private readonly AdminUrlGenerator $adminUrlGenerator,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Product::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('produit')
            ->setEntityLabelInPlural('produits')
            ->setSearchFields(['name', 'maker']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(LowStockFilter::new());
    }

    public function configureActions(Actions $actions): Actions
    {
        $ajuster = Action::new('adjustStock', 'Ajuster le stock', 'package')
            ->linkToCrudAction('adjustStock');
        $historique = Action::new('stockHistory', 'Historique du stock', 'history')
            ->linkToUrl(fn (Product $product): string => $this->adminUrlGenerator
                ->unsetAll()
                ->setDashboard(DashboardController::class)
                ->setController(StockMovementCrudController::class)
                ->setAction(Action::INDEX)
                ->set('filters', ['product' => ['comparison' => '=', 'value' => (string) $product->getId()]])
                ->generateUrl());

        return $actions
            ->add(Crud::PAGE_DETAIL, $ajuster)
            ->add(Crud::PAGE_DETAIL, $historique)
            ->add(Crud::PAGE_INDEX, $ajuster);
    }

    /**
     * Ajustement manuel du stock : variation signée + motif obligatoire (GET : formulaire, POST : application).
     */
    #[AdminRoute(path: '/{id}/ajuster-stock', name: 'adjust_stock', options: ['methods' => ['GET', 'POST']])]
    public function adjustStock(#[MapEntity(id: 'id')] Product $product, Request $request): Response
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        $retour = $this->adminUrlGenerator
            ->unsetAll()
            ->setDashboard(DashboardController::class)
            ->setController(self::class)
            ->setAction(Action::DETAIL)
            ->setEntityId((string) $product->getId())
            ->generateUrl();

        $form = $this->createForm(StockAdjustmentFormType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $issue = $this->stockManager->adjust($product, $form->getData(), $user);

            if (StockAdjustmentOutcome::Applied === $issue) {
                $this->addFlash('success', 'Le stock a été ajusté.');

                return $this->redirect($retour);
            }

            $form->addError(new FormError(match ($issue) {
                StockAdjustmentOutcome::WouldBeNegative => 'Cet ajustement rendrait le stock négatif.',
                StockAdjustmentOutcome::ExceedsMaximum => 'Cet ajustement dépasserait le stock maximal autorisé.',
                default => 'Ce produit n\'existe plus.',
            }));
        }

        return $this->render('admin/stock/adjust.html.twig', [
            'form' => $form,
            'product' => $product,
            'back_url' => $retour,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id', 'Identifiant')
            ->onlyOnDetail();

        yield TextField::new('name', 'Nom')
            ->setRequired(true);

        yield TextField::new('maker', 'Luthier / atelier')
            ->onlyOnIndex();

        yield TextareaField::new('description', 'Description')
            ->hideOnIndex();

        $categories = [];
        foreach (InstrumentCategory::cases() as $category) {
            $categories[$category->label()] = $category;
        }

        yield ChoiceField::new('category', 'Catégorie')
            ->setChoices($categories)
            ->setRequired(true)
            ->onlyOnForms();

        // Index et détail : icône + libellé.
        yield Field::new('category', 'Catégorie')
            ->setTemplatePath('admin/field/category.html.twig')
            ->hideOnForm();

        yield MoneyField::new('priceInCents', 'Prix')
            ->setCurrency('EUR')
            ->setStoredAsCents(true)
            ->setFormTypeOption('input', 'integer');

        // Stock saisi à la création seulement : en édition, le champ est désactivé (non soumis),
        // pour qu'un formulaire ouvert avant un paiement n'écrase pas le stock décrémenté (audit étape 11, M2).
        yield IntegerField::new('stock', 'Stock')
            ->setFormTypeOption('disabled', Crud::PAGE_EDIT === $pageName)
            ->onlyOnForms();

        // Index et détail : badge « Rupture » à 0.
        yield Field::new('stock', 'Stock')
            ->setTemplatePath('admin/field/stock.html.twig')
            ->hideOnForm();

        yield IntegerField::new('lowStockThreshold', 'Seuil d\'alerte de stock')
            ->setHelp('Vide = aucune alerte (instruments, pièces uniques). Alerte quand le stock est inférieur ou égal.')
            ->setFormTypeOption('required', false)
            ->hideOnIndex();

        yield Field::new('stockMovements', 'Derniers mouvements de stock')
            ->setVirtual(true)
            ->setTemplatePath('admin/field/stock_movements.html.twig')
            ->formatValue(fn (mixed $value, Product $product): array => $this->movements->findLatestByProduct($product, 20))
            ->onlyOnDetail();

        yield BooleanField::new('featured', 'Sélection d\'exception')
            ->renderAsSwitch(false)
            ->onlyOnIndex();

        // Upload seul (formulaires). Pas de case « supprimer » : Vich ne supprime aucun fichier.
        yield Field::new('imageFile', 'Image')
            ->setFormType(VichImageType::class)
            ->setFormTypeOptions([
                'allow_delete' => false,
                'download_uri' => false,
            ])
            ->onlyOnForms();

        // Nom de fichier seul en base, affichage uniquement.
        yield ImageField::new('imageFilename', 'Image')
            ->setBasePath('uploads/products')
            ->hideOnForm();

        yield FormField::addFieldset('Fiche technique');

        yield TextField::new('maker', 'Luthier / atelier')
            ->hideOnIndex()
            ->setRequired(false);

        yield TextField::new('size', 'Taille / format')
            ->hideOnIndex()
            ->setHelp('Par exemple « 4/4 » ou « 40,5 cm ».');

        yield IntegerField::new('yearMade', 'Année')
            ->hideOnIndex()
            ->setNumberFormat('%d');

        yield TextField::new('origin', 'Origine (ville, pays)')
            ->hideOnIndex();

        yield TextField::new('woods', 'Bois et matériaux')
            ->hideOnIndex();

        yield TextareaField::new('provenance', 'Provenance / historique')
            ->hideOnIndex();

        yield BooleanField::new('hasCertificate', 'Certificat d\'authenticité')
            ->renderAsSwitch(false)
            ->hideOnIndex();

        yield TextareaField::new('includedServices', 'Services inclus')
            ->hideOnIndex()
            ->setHelp('Un service par ligne.');

        yield FormField::addFieldset('Mise en avant');

        yield BooleanField::new('featured', 'Sélection d\'exception')
            ->renderAsSwitch(false)
            ->hideOnIndex();

        yield DateTimeField::new('createdAt', 'Créé le')
            ->onlyOnDetail();

        yield DateTimeField::new('updatedAt', 'Modifié le')
            ->onlyOnDetail();
    }
}
