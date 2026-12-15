<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\ContactRequest;
use App\Enum\ContactRequestStatus;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Config\KeyValueStore;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\DateTimeFilter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Messages du formulaire de contact : consultation, changement de statut (seul champ éditable) et suppression
 * (droit à l'effacement). Pas de création : les messages viennent du formulaire public.
 *
 * @extends AbstractCrudController<ContactRequest>
 */
#[IsGranted('ROLE_ADMIN')]
class ContactRequestCrudController extends AbstractCrudController
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public static function getEntityFqcn(): string
    {
        return ContactRequest::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('message de contact')
            ->setEntityLabelInPlural('messages de contact')
            ->setSearchFields(['name', 'email', 'subject'])
            ->setDefaultSort(['createdAt' => 'DESC', 'id' => 'DESC']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->disable(Action::NEW)
            ->add(Crud::PAGE_INDEX, Action::DETAIL);
    }

    public function configureFilters(Filters $filters): Filters
    {
        $statuses = [];
        foreach (ContactRequestStatus::cases() as $status) {
            $statuses[$status->label()] = $status->value;
        }

        return $filters
            ->add(ChoiceFilter::new('status', 'Statut')->setChoices($statuses))
            ->add(DateTimeFilter::new('createdAt', 'Reçu le'));
    }

    /**
     * Ouvrir le détail d'un message « nouveau » le passe en « lu ».
     *
     * @param AdminContext<ContactRequest> $context
     */
    public function detail(AdminContext $context): KeyValueStore|Response
    {
        $request = $context->getEntity()->getInstance();
        if ($request instanceof ContactRequest && ContactRequestStatus::New === $request->getStatus()) {
            $request->changeStatus(ContactRequestStatus::Read);
            $this->entityManager->flush();
        }

        return parent::detail($context);
    }

    public function configureFields(string $pageName): iterable
    {
        $statuses = array_combine(
            array_map(static fn (ContactRequestStatus $s): string => $s->label(), ContactRequestStatus::cases()),
            ContactRequestStatus::cases(),
        );

        yield DateTimeField::new('createdAt', 'Reçu le')->hideOnForm();

        yield TextField::new('name', 'Nom')->hideOnForm();

        yield EmailField::new('email', 'E-mail')->hideOnForm();

        yield TextField::new('subject', 'Objet')->hideOnForm();

        // Index et détail : badge sobre ; formulaire : liste des statuts (seul champ modifiable).
        yield ChoiceField::new('status', 'Statut')
            ->setChoices($statuses)
            ->setTemplatePath('admin/field/contact_status.html.twig');

        yield TextareaField::new('message', 'Message')
            ->onlyOnDetail();

        yield AssociationField::new('customer', 'Client')
            ->setCrudController(UserCrudController::class)
            // Prénom et nom du client (email s'ils sont vides) au lieu de « User #<uuid> ».
            ->formatValue(static function (mixed $value, ContactRequest $message): ?string {
                $client = $message->getCustomer();
                if (null === $client) {
                    return null;
                }
                $nom = $client->getFullName();

                return null === $nom ? $client->getEmail() : $nom.' ('.$client->getEmail().')';
            })
            ->onlyOnDetail();

        yield BooleanField::new('notified', 'Email transmis à la maison')
            ->renderAsSwitch(false)
            ->onlyOnDetail();

        yield DateTimeField::new('processedAt', 'Traité le')->onlyOnDetail();
    }
}
