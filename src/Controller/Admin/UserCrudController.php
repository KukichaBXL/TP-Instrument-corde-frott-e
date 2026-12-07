<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\User;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** @extends AbstractCrudController<User> */
#[IsGranted('ROLE_ADMIN')]
class UserCrudController extends AbstractCrudController
{
    public function __construct(private readonly Security $security)
    {
    }

    public static function getEntityFqcn(): string
    {
        return User::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('utilisateur')
            ->setEntityLabelInPlural('utilisateurs')
            ->setSearchFields(['email']);
    }

    public function configureActions(Actions $actions): Actions
    {
        // Pas de création (inscription publique) ni de suppression (Order.customer en RESTRICT).
        return $actions
            ->disable(Action::NEW, Action::DELETE, Action::BATCH_DELETE);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id', 'Identifiant')
            ->onlyOnDetail();

        // Affichage seul : l'e-mail n'est pas modifiable depuis l'administration.
        yield EmailField::new('email', 'E-mail')
            ->setDisabled(true);

        // Un administrateur ne peut pas retirer ROLE_ADMIN à son propre compte :
        // un champ désactivé n'est pas soumis par le formulaire.
        $editedUser = $this->getContext()?->getEntity()->getInstance();
        $currentUser = $this->security->getUser();
        $isOwnAccount = $editedUser instanceof User
            && $currentUser instanceof User
            && $editedUser->getId()->equals($currentUser->getId());

        yield ChoiceField::new('roles', 'Rôles')
            ->allowMultipleChoices()
            ->renderExpanded()
            ->setChoices(['Administrateur' => 'ROLE_ADMIN'])
            ->setDisabled($isOwnAccount)
            ->onlyOnForms();

        // Index et détail : badge Administrateur / Client.
        yield Field::new('roles', 'Rôle')
            ->setTemplatePath('admin/field/roles.html.twig')
            ->hideOnForm();

        yield DateTimeField::new('createdAt', 'Inscrit le')
            ->hideOnForm();
    }
}
