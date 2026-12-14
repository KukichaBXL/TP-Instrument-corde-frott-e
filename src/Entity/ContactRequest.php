<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ContactRequestStatus;
use App\Repository\ContactRequestRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Message reçu par le formulaire de contact, conservé avant l'envoi de l'email (ADR 0008 §4).
 * Aucune adresse IP n'est stockée ; purge par `app:contact:purge`.
 */
#[ORM\Entity(repositoryClass: ContactRequestRepository::class)]
#[ORM\Index(name: 'IDX_CONTACT_REQUEST_STATUS_DATE', fields: ['status', 'createdAt'])]
class ContactRequest
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20, enumType: ContactRequestStatus::class)]
    private ContactRequestStatus $status = ContactRequestStatus::New;

    /** Email à la maison parti (true) ou non (échec SMTP) : le message reste de toute façon enregistré. */
    #[ORM\Column]
    private bool $notified = false;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $processedAt = null;

    public function __construct(
        #[ORM\Column(length: 100)]
        private string $name,
        #[ORM\Column(length: 180)]
        private string $email,
        /** Clé du choix du formulaire (valeur française de `ContactFormType::SUBJECTS`). */
        #[ORM\Column(length: 50)]
        private string $subject,
        #[ORM\Column(type: Types::TEXT)]
        private string $message,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
        private ?User $customer = null,
    ) {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getSubject(): string
    {
        return $this->subject;
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    public function getCustomer(): ?User
    {
        return $this->customer;
    }

    public function getStatus(): ContactRequestStatus
    {
        return $this->status;
    }

    public function isNotified(): bool
    {
        return $this->notified;
    }

    public function markNotified(): void
    {
        $this->notified = true;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getProcessedAt(): ?\DateTimeImmutable
    {
        return $this->processedAt;
    }

    /** Change le statut : `processedAt` est renseigné au passage à « traité », remis à zéro sinon. */
    public function changeStatus(ContactRequestStatus $status): void
    {
        $this->status = $status;
        $this->processedAt = ContactRequestStatus::Processed === $status
            ? ($this->processedAt ?? new \DateTimeImmutable())
            : null;
    }

    /** Pour EasyAdmin (formulaire d'édition du statut). */
    public function setStatus(ContactRequestStatus $status): void
    {
        $this->changeStatus($status);
    }
}
