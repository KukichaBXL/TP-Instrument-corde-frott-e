<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Exception\CheckoutException;
use App\Service\CartService;
use App\Service\CheckoutService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
final class CheckoutController extends AbstractController
{
    public function __construct(
        private readonly CartService $cartService,
        private readonly CheckoutService $checkoutService,
    ) {
    }

    #[Route('/commande', name: 'app_checkout', methods: ['GET'])]
    public function index(): Response
    {
        $cart = $this->cartService->getCart();
        if ($cart->isEmpty()) {
            $this->addFlash('warning', 'Votre panier est vide.');

            return $this->redirectToRoute('app_cart');
        }

        return $this->render('checkout/index.html.twig', ['cart' => $cart]);
    }

    #[Route('/commande', name: 'app_checkout_place', methods: ['POST'])]
    #[IsCsrfTokenValid('checkout', tokenKey: '_token')]
    public function place(#[CurrentUser] User $user): Response
    {
        try {
            $order = $this->checkoutService->placeOrder($user);
        } catch (CheckoutException $exception) {
            $this->addFlash('warning', $exception->getMessage());

            return $this->redirectToRoute('app_cart');
        }

        $this->addFlash('success', 'Votre commande a bien été enregistrée.');

        // Étape 10 : viser app_payment_start à la place de la page de la commande.
        return $this->redirectToRoute('app_order_show', ['id' => $order->getId()]);
    }
}
