<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Address;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Un client ne peut modifier ou supprimer que ses propres adresses.
 *
 * @extends Voter<string, Address>
 */
final class AddressVoter extends Voter
{
    public const EDIT = 'ADDRESS_EDIT';
    public const DELETE = 'ADDRESS_DELETE';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [self::EDIT, self::DELETE], true) && $subject instanceof Address;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();

        return $user instanceof User && $subject->getOwner()->getId()->equals($user->getId());
    }
}
