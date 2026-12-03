<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\Cart;
use App\Dto\CartLine;
use App\Entity\Product;
use App\Repository\ProductRepository;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Panier stocké en session : uniquement des paires [uuid RFC 4122 du produit => quantité].
 */
final class CartService
{
    public const SESSION_KEY = 'cart';
    public const MAX_QUANTITY_PER_LINE = 10;

    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly ProductRepository $products,
    ) {
    }

    /**
     * Ajoute (cumul) et plafonne ; retourne la quantité effective de la ligne (0 si refusé : rupture).
     */
    public function add(Product $product, int $quantity = 1): int
    {
        if ($quantity < 1) {
            throw new \InvalidArgumentException('La quantité à ajouter doit être au moins égale à 1.');
        }

        $max = self::maxFor($product);
        if ($max < 1) {
            return 0;
        }

        $key = $product->getId()->toRfc4122();
        $lines = $this->read();
        $effective = min($max, ($lines[$key] ?? 0) + $quantity);
        $lines[$key] = $effective;
        $this->write($lines);

        return $effective;
    }

    /**
     * Fixe la quantité ; <= 0 ou produit inconnu : ligne retirée et retour 0 ; sinon quantité plafonnée.
     */
    public function setQuantity(Uuid $productId, int $quantity): int
    {
        if ($quantity <= 0) {
            $this->remove($productId);

            return 0;
        }

        $product = $this->products->find($productId);
        if (null === $product || self::maxFor($product) < 1) {
            $this->remove($productId);

            return 0;
        }

        $effective = min(self::maxFor($product), $quantity);
        $lines = $this->read();
        $lines[$productId->toRfc4122()] = $effective;
        $this->write($lines);

        return $effective;
    }

    public function remove(Uuid $productId): void
    {
        $lines = $this->read();
        unset($lines[$productId->toRfc4122()]);
        $this->write($lines);
    }

    public function clear(): void
    {
        $this->session()?->remove(self::SESSION_KEY);
    }

    /**
     * Panier enrichi, nettoyé et plafonné ; une seule requête produits.
     */
    public function getCart(): Cart
    {
        $raw = $this->session()?->get(self::SESSION_KEY, []);
        if (!\is_array($raw) || [] === $raw) {
            return new Cart([], 0, 0);
        }

        $adjusted = false;
        $quantities = [];
        $ids = [];
        foreach ($raw as $key => $value) {
            if (!\is_string($key) || !Uuid::isValid($key) || !\is_int($value) || $value < 1) {
                $adjusted = true;
                continue;
            }
            $uuid = Uuid::fromString($key);
            $quantities[$uuid->toRfc4122()] = $value;
            $ids[] = $uuid;
        }

        $products = $this->products->findIndexedByIds($ids);
        $lines = [];
        $clean = [];
        $subtotal = 0;
        $total = 0;
        foreach ($quantities as $key => $quantity) {
            $product = $products[$key] ?? null;
            if (null === $product) {
                $adjusted = true;
                continue;
            }
            $max = self::maxFor($product);
            if ($max < 1) {
                $adjusted = true;
                continue;
            }
            if ($quantity > $max) {
                $quantity = $max;
                $adjusted = true;
            }
            $lineTotal = $product->getPriceInCents() * $quantity;
            $lines[] = new CartLine($product, $quantity, $lineTotal);
            $clean[$key] = $quantity;
            $subtotal += $lineTotal;
            $total += $quantity;
        }

        if ($adjusted) {
            $this->write($clean);
        }

        return new Cart($lines, $subtotal, $total, $adjusted);
    }

    /**
     * Nombre total d'articles lu en session seule (sans base) ; 0 sans démarrer de session si la requête n'en a pas.
     */
    public function getTotalQuantity(): int
    {
        $request = $this->requestStack->getCurrentRequest();
        if (null === $request || !$request->hasPreviousSession()) {
            return 0;
        }

        $raw = $request->getSession()->get(self::SESSION_KEY, []);
        if (!\is_array($raw)) {
            return 0;
        }

        $total = 0;
        foreach ($raw as $value) {
            if (\is_int($value) && $value > 0) {
                $total += $value;
            }
        }

        return $total;
    }

    private static function maxFor(Product $product): int
    {
        return min($product->getStock(), self::MAX_QUANTITY_PER_LINE);
    }

    private function session(): ?SessionInterface
    {
        $request = $this->requestStack->getCurrentRequest();

        return null !== $request && $request->hasSession() ? $request->getSession() : null;
    }

    /**
     * @return array<string, int>
     */
    private function read(): array
    {
        $raw = $this->session()?->get(self::SESSION_KEY, []);
        if (!\is_array($raw)) {
            return [];
        }

        return array_filter($raw, static fn (mixed $q, mixed $k): bool => \is_string($k) && \is_int($q) && $q >= 1, \ARRAY_FILTER_USE_BOTH);
    }

    /**
     * @param array<string, int> $lines
     */
    private function write(array $lines): void
    {
        $session = $this->session();
        if (null === $session) {
            return;
        }
        if ([] === $lines) {
            $session->remove(self::SESSION_KEY);

            return;
        }
        $session->set(self::SESSION_KEY, $lines);
    }
}
