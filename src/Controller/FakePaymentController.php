<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Order;
use App\Payment\FakePaymentGateway;
use App\Payment\PaymentGatewayInterface;
use App\Payment\PaymentOutcome;
use App\Payment\PaymentResult;
use App\Payment\PaymentResultHandler;
use App\Security\Voter\OrderVoter;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Écran de paiement simulé (aucune donnée bancaire). Actif uniquement si la passerelle factice est l'alias courant.
 */
#[IsGranted('ROLE_USER')]
final class FakePaymentController extends AbstractController
{
    public function __construct(
        private readonly PaymentGatewayInterface $gateway,
        private readonly PaymentResultHandler $resultHandler,
    ) {
    }

    #[Route('/paiement-factice/{id}', name: 'app_fake_payment_show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(OrderVoter::VIEW, 'order')]
    public function show(#[MapEntity(id: 'id')] Order $order): Response
    {
        $this->assertFakeGatewayActive();

        if (!$order->getCustomer()->isVerified()) {
            $this->addFlash('warning', 'flash.payment.verify_first');

            return $this->redirectToRoute('app_order_show', ['id' => $order->getId()]);
        }

        if (!$order->isPendingPayment()) {
            $this->addFlash('warning', 'flash.payment.not_payable');

            return $this->redirectToRoute('app_order_show', ['id' => $order->getId()]);
        }

        return $this->render('payment/fake.html.twig', ['order' => $order]);
    }

    #[Route(
        '/paiement-factice/{id}/{result}',
        name: 'app_fake_payment_submit',
        requirements: ['id' => Requirement::UUID, 'result' => 'succes|echec|abandon'],
        methods: ['POST'],
    )]
    #[IsGranted(OrderVoter::VIEW, 'order')]
    #[IsCsrfTokenValid(new Expression('"fake_payment_" ~ args["order"].getId()'), tokenKey: '_token')]
    public function submit(#[MapEntity(id: 'id')] Order $order, PaymentResult $result): Response
    {
        $this->assertFakeGatewayActive();

        if (!$order->getCustomer()->isVerified()) {
            $this->addFlash('warning', 'flash.payment.verify_first');

            return $this->redirectToRoute('app_order_show', ['id' => $order->getId()]);
        }

        [$type, $message] = match ($this->resultHandler->handle($order, $result)) {
            PaymentOutcome::Paid => ['success', 'flash.payment.accepted'],
            PaymentOutcome::Failed => ['danger', 'flash.payment.refused'],
            PaymentOutcome::Cancelled => ['info', 'flash.payment.abandoned'],
            PaymentOutcome::OutOfStock => ['warning', 'flash.payment.out_of_stock'],
            PaymentOutcome::NotPayable => ['warning', 'flash.payment.not_payable'],
        };
        $this->addFlash($type, $message);

        return $this->redirectToRoute('app_order_show', ['id' => $order->getId()]);
    }

    private function assertFakeGatewayActive(): void
    {
        if (!$this->gateway instanceof FakePaymentGateway) {
            throw $this->createNotFoundException();
        }
    }
}
