<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Address;
use App\Entity\User;
use App\Exception\CheckoutException;
use App\Form\CheckoutFormType;
use App\Repository\AddressRepository;
use App\Service\CartService;
use App\Service\CheckoutService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
final class CheckoutController extends AbstractController
{
    public function __construct(
        private readonly CartService $cartService,
        private readonly CheckoutService $checkoutService,
        private readonly AddressRepository $addresses,
    ) {
    }

    #[Route('/commande', name: 'app_checkout', methods: ['GET'])]
    public function index(#[CurrentUser] User $user): Response
    {
        $cart = $this->cartService->getCart();
        if ($cart->isEmpty()) {
            $this->addFlash('warning', 'Votre panier est vide.');

            return $this->redirectToRoute('app_cart');
        }

        $form = $this->createCheckoutForm($user);

        return $this->renderCheckout($form, $user);
    }

    #[Route('/commande', name: 'app_checkout_place', methods: ['POST'])]
    public function place(Request $request, #[CurrentUser] User $user): Response
    {
        if (!$user->isVerified()) {
            $this->addFlash('warning', CheckoutException::emailNotVerified()->getMessage());

            return $this->redirectToRoute('app_checkout');
        }

        $form = $this->createCheckoutForm($user)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{address: Address} $data */
            $data = $form->getData();

            try {
                $order = $this->checkoutService->placeOrder($user, $data['address']);
            } catch (CheckoutException $exception) {
                $this->addFlash('warning', $exception->getMessage());

                return $this->redirectToRoute('app_cart');
            }

            $this->addFlash('success', 'Commande enregistrée : procédez au paiement.');

            return $this->redirectToRoute('app_payment_start', ['id' => $order->getId()]);
        }

        return $this->renderCheckout($form, $user, Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /**
     * Formulaire de choix d'adresse, l'adresse par défaut du client étant présélectionnée.
     *
     * @return FormInterface<array{address: ?Address}>
     */
    private function createCheckoutForm(User $user): FormInterface
    {
        return $this->createForm(
            CheckoutFormType::class,
            ['address' => $this->addresses->findDefaultByOwner($user)],
            ['customer' => $user],
        );
    }

    /**
     * @param FormInterface<array{address: ?Address}> $form
     */
    private function renderCheckout(FormInterface $form, User $user, int $status = Response::HTTP_OK): Response
    {
        return $this->render('checkout/index.html.twig', [
            'cart' => $this->cartService->getCart(),
            'form' => $form,
            'hasAddress' => $this->addresses->countByOwner($user) > 0,
        ], new Response(status: $status));
    }
}
