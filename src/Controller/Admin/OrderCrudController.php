<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Order;
use App\Form\OrderNoteFormType;
use App\Form\RefundFormType;
use App\Form\ShipmentFormType;
use App\Service\Admin\OrderNoteUpdater;
use App\Service\AdminOrderTransitioner;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\FormField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Commandes : le statut ne s'édite jamais ici ; les transitions (expédier, annuler, rembourser) passent
 * par des pages-formulaires (CSRF dans le corps) qui délèguent à AdminOrderTransitioner, donc au workflow `order_process`.
 *
 * @extends AbstractCrudController<Order>
 */
#[IsGranted('ROLE_ADMIN')]
class OrderCrudController extends AbstractCrudController
{
    public function __construct(
        #[Target('order_process')] private readonly WorkflowInterface $orderProcess,
        private readonly AdminOrderTransitioner $transitioner,
        private readonly OrderNoteUpdater $noteUpdater,
        private readonly AdminUrlGenerator $adminUrlGenerator,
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

        // Lien « Consulter » sur chaque ligne de la liste : les opérations (expédier, annuler,
        // rembourser, note interne) ne sont proposées que sur la page de détail.
        $actions->add(Crud::PAGE_INDEX, Action::DETAIL);

        // Jamais d'action `pay` ni `checkout` : liste blanche portée par AdminOrderTransitioner.
        $definitions = [
            'ship' => ['Expédier', 'truck-delivery', 'shipOrder'],
            'cancel' => ['Annuler', 'ban', 'cancelOrder'],
            'refund' => ['Rembourser', 'credit-card-refund', 'refundOrder'],
        ];

        foreach ($definitions as $transition => [$libelle, $icone, $methode]) {
            $actions->add(Crud::PAGE_DETAIL, Action::new('transition_'.$transition, $libelle, $icone)
                ->setCssClass('adm-action adm-action--'.$transition)
                ->linkToCrudAction($methode)
                ->displayIf(fn (Order $order): bool => $this->orderProcess->can($order, $transition)));
        }

        return $actions->add(Crud::PAGE_DETAIL, Action::new('editNote', 'Note interne', 'notes')
            ->setCssClass('adm-action adm-action--note')
            ->linkToCrudAction('editNote'));
    }

    #[AdminRoute(path: '/{id}/expedier', name: 'ship', options: ['methods' => ['GET', 'POST']])]
    public function shipOrder(#[MapEntity(id: 'id')] Order $order, Request $request): Response
    {
        $form = $this->createForm(ShipmentFormType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            return $this->conclure(
                $order,
                $this->transitioner->ship($order, $form->getData()),
                'La commande a été marquée comme expédiée ; le client a été prévenu par email.',
            );
        }

        return $this->afficherFormulaire($order, $form, 'ship', 'Expédier la commande', 'Marquer comme expédiée', 'Le client recevra un email avec le transporteur et le numéro de suivi.');
    }

    #[AdminRoute(path: '/{id}/annuler', name: 'cancel', options: ['methods' => ['GET', 'POST']])]
    public function cancelOrder(#[MapEntity(id: 'id')] Order $order, Request $request): Response
    {
        // Formulaire vide : il ne porte que le jeton CSRF (dans le corps de la requête).
        $form = $this->createFormBuilder()->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            return $this->conclure(
                $order,
                $this->transitioner->cancel($order),
                'La commande a été annulée ; le client a été prévenu par email.',
            );
        }

        return $this->afficherFormulaire($order, $form, 'cancel', 'Annuler la commande', 'Confirmer l\'annulation', 'Le client recevra un email d\'annulation. Cette action est définitive.');
    }

    #[AdminRoute(path: '/{id}/rembourser', name: 'refund', options: ['methods' => ['GET', 'POST']])]
    public function refundOrder(#[MapEntity(id: 'id')] Order $order, Request $request): Response
    {
        $form = $this->createForm(RefundFormType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            return $this->conclure(
                $order,
                $this->transitioner->refund($order, $form->getData()),
                'La commande a été remboursée ; le client a été prévenu par email.',
            );
        }

        return $this->afficherFormulaire($order, $form, 'refund', 'Rembourser la commande', 'Confirmer le remboursement', 'Remboursement total, enregistré localement : aucun appel à une passerelle de paiement. Le client recevra un email.');
    }

    #[AdminRoute(path: '/{id}/note', name: 'note', options: ['methods' => ['GET', 'POST']])]
    public function editNote(#[MapEntity(id: 'id')] Order $order, Request $request): Response
    {
        $form = $this->createForm(OrderNoteFormType::class, null, ['current_note' => $order->getInternalNote()]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->noteUpdater->update($order, $form->getData());
            $this->addFlash('success', 'La note interne a été enregistrée.');

            return $this->redirect($this->urlDetail($order));
        }

        return $this->afficherFormulaire($order, $form, 'note', 'Note interne', 'Enregistrer la note', null);
    }

    /**
     * Flash puis retour au détail, que la transition ait été appliquée ou non (état changé entre-temps).
     */
    private function conclure(Order $order, bool $appliquee, string $messageSucces): Response
    {
        if ($appliquee) {
            $this->addFlash('success', $messageSucces);
        } else {
            $this->addFlash('danger', 'Cette opération est impossible dans l\'état actuel de la commande.');
        }

        return $this->redirect($this->urlDetail($order));
    }

    /**
     * @param FormInterface<mixed> $form
     */
    private function afficherFormulaire(Order $order, FormInterface $form, string $operation, string $titre, string $libelleBouton, ?string $intro): Response
    {
        // Une transition devenue impossible (statut changé) ne propose plus de formulaire.
        if ('note' !== $operation && !$this->orderProcess->can($order, $operation)) {
            $this->addFlash('danger', 'Cette opération est impossible dans l\'état actuel de la commande.');

            return $this->redirect($this->urlDetail($order));
        }

        return $this->render('admin/order/operation.html.twig', [
            'order' => $order,
            'form' => $form,
            'operation' => $operation,
            'title' => $titre,
            'submit_label' => $libelleBouton,
            'intro' => $intro,
            'back_url' => $this->urlDetail($order),
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    private function urlDetail(Order $order): string
    {
        return $this->adminUrlGenerator
            ->unsetAll()
            ->setDashboard(DashboardController::class)
            ->setController(self::class)
            ->setAction(Action::DETAIL)
            ->setEntityId((string) $order->getId())
            ->generateUrl();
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

        yield FormField::addFieldset('Suivi de la commande')->onlyOnDetail();

        yield DateTimeField::new('paidAt', 'Payée le')->onlyOnDetail();
        yield DateTimeField::new('shippedAt', 'Expédiée le')->onlyOnDetail();
        yield DateTimeField::new('cancelledAt', 'Annulée le')->onlyOnDetail();
        yield DateTimeField::new('refundedAt', 'Remboursée le')->onlyOnDetail();

        yield Field::new('shippingCarrier', 'Transporteur')
            ->setTemplatePath('admin/field/carrier.html.twig')
            ->onlyOnDetail();
        yield TextField::new('trackingNumber', 'Numéro de suivi')->onlyOnDetail();
        yield TextField::new('refundReason', 'Motif du remboursement (interne)')->onlyOnDetail();
        yield TextareaField::new('internalNote', 'Note interne')->onlyOnDetail();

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
