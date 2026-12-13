<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Order;
use App\Service\AdminOrderTransitioner;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Commandes en lecture seule : le statut ne s'édite jamais ici ; les transitions
 * passent par le workflow `order_process` (étape suivante, dev-symfony).
 *
 * @extends AbstractCrudController<Order>
 */
#[IsGranted('ROLE_ADMIN')]
class OrderCrudController extends AbstractCrudController
{
    public function __construct(
        #[Target('order_process')] private readonly WorkflowInterface $orderProcess,
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Order::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('commande')
            ->setEntityLabelInPlural('commandes')
            ->setSearchFields(['customer.email'])
            ->setDefaultSort(['createdAt' => 'DESC']);
    }

    public function configureActions(Actions $actions): Actions
    {
        $actions->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE);

        // Jamais d'action `pay` ni `checkout` : liste blanche portée par AdminOrderTransitioner.
        $libelles = ['ship' => 'Expédier', 'cancel' => 'Annuler', 'refund' => 'Rembourser'];
        $icones = ['ship' => 'truck-delivery', 'cancel' => 'ban', 'refund' => 'credit-card-refund'];

        foreach (AdminOrderTransitioner::TRANSITIONS as $transition) {
            $action = Action::new('transition_'.$transition, $libelles[$transition], $icones[$transition])
                ->setCssClass('adm-action adm-action--'.$transition)
                ->renderAsForm()
                ->linkToUrl(fn (Order $order): string => $this->urlTransition($order, $transition))
                ->displayIf(fn (Order $order): bool => $this->orderProcess->can($order, $transition));

            $actions->add(Crud::PAGE_DETAIL, $action);
        }

        return $actions;
    }

    private function urlTransition(Order $order, string $transition): string
    {
        $jeton = $this->csrfTokenManager
            ->getToken('admin_order_'.$transition.'_'.$order->getId())
            ->getValue();

        return $this->generateUrl('app_admin_order_transition', [
            'id' => (string) $order->getId(),
            'transition' => $transition,
            '_token' => $jeton,
        ]);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id', 'Identifiant')
            ->onlyOnDetail();

        yield TextField::new('customer.email', 'Client')
            ->hideOnForm();

        // Affichage seul : jamais éditable ; badge sobre (icône + libellé + style de trait).
        yield Field::new('status', 'Statut')
            ->setTemplatePath('admin/field/status.html.twig')
            ->hideOnForm();

        yield MoneyField::new('totalInCents', 'Total')
            ->setCurrency('EUR')
            ->setStoredAsCents(true)
            ->hideOnForm();

        yield DateTimeField::new('createdAt', 'Passée le')
            ->hideOnForm();

        yield DateTimeField::new('updatedAt', 'Mise à jour le')
            ->onlyOnDetail();

        // Adresse de livraison figée à la commande (objet-valeur), détail seulement.
        yield Field::new('shippingAddress', 'Livraison')
            ->setTemplatePath('admin/order/shipping_address.html.twig')
            ->onlyOnDetail();

        // Snapshot des lignes (archive immuable) : template dédié, détail seulement.
        yield Field::new('items', 'Articles')
            ->setTemplatePath('admin/order/items.html.twig')
            ->onlyOnDetail();
    }
}
