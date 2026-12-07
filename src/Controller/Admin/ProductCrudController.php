<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Product;
use App\Enum\InstrumentCategory;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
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
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Vich\UploaderBundle\Form\Type\VichImageType;

/** @extends AbstractCrudController<Product> */
#[IsGranted('ROLE_ADMIN')]
class ProductCrudController extends AbstractCrudController
{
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
