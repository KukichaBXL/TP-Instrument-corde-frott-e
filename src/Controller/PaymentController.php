<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Order;
use App\Payment\PaymentGatewayInterface;
use App\Security\Voter\OrderVoter;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
final class PaymentController extends AbstractController
{
    public function __construct(private readonly PaymentGatewayInterface $gateway)
    {
    }

    #[Route('/paiement/{id}', name: 'app_payment_start', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(OrderVoter::VIEW, 'order')]
    public function start(#[MapEntity(id: 'id')] Order $order): Response
    {
        if (!$order->getCustomer()->isVerified()) {
            $this->addFlash('warning', 'Confirmez votre adresse e-mail avant de payer : un lien vous a été envoyé à l\'inscription.');

            return $this->redirectToRoute('app_order_show', ['id' => $order->getId()]);
        }

        if (!$order->isPendingPayment()) {
            $this->addFlash('warning', 'Cette commande n\'est pas en attente de paiement.');

            return $this->redirectToRoute('app_order_show', ['id' => $order->getId()]);
        }

        return $this->redirect($this->gateway->createPaymentUrl($order));
    }
}
