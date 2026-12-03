<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Order;
use App\Service\AdminOrderTransitioner;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Transitions de commande depuis le back-office (ship, cancel, refund uniquement).
 */
#[IsGranted('ROLE_ADMIN')]
final class OrderTransitionController extends AbstractController
{
    public function __construct(
        private readonly AdminOrderTransitioner $transitioner,
        private readonly AdminUrlGenerator $adminUrlGenerator,
    ) {
    }

    #[Route(
        '/admin/transitions-commande/{id}/{transition}',
        name: 'app_admin_order_transition',
        requirements: ['id' => Requirement::UUID, 'transition' => 'ship|cancel|refund'],
        methods: ['POST'],
    )]
    #[IsCsrfTokenValid(
        new Expression('"admin_order_" ~ args["transition"] ~ "_" ~ args["order"].getId()'),
        tokenKey: '_token',
        tokenSource: IsCsrfTokenValid::SOURCE_QUERY,
    )]
    public function __invoke(
        #[MapEntity(id: 'id')] Order $order,
        string $transition,
    ): RedirectResponse {
        if ($this->transitioner->apply($order, $transition)) {
            $this->addFlash('success', 'La transition a été appliquée à la commande.');
        } else {
            $this->addFlash('danger', 'Cette transition est impossible dans l\'état actuel de la commande.');
        }

        $url = $this->adminUrlGenerator
            ->setDashboard(DashboardController::class)
            ->setController(OrderCrudController::class)
            ->setAction(Action::DETAIL)
            ->setEntityId((string) $order->getId())
            ->generateUrl();

        return $this->redirect($url);
    }
}
