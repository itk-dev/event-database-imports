<?php

namespace App\Entity;

use App\Model\Indexing\IndexNames;
use App\Repository\EventRepository;
use App\Service\Indexing\IndexItemInterface;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Blameable\Traits\BlameableEntity;
use Gedmo\Mapping\Annotation\Timestampable;
use Gedmo\SoftDeleteable\Traits\SoftDeleteableEntity;
use Gedmo\Timestampable\Traits\TimestampableEntity;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedPath;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: EventRepository::class)]
class Event implements IndexItemInterface, EditableEntityInterface, \Stringable
{
    use TimestampableEntity;
    use SoftDeleteableEntity;
    use BlameableEntity;
    use EditableEntity;
    public const int EXCERPT_MAX_LENGTH = 255;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups([IndexNames::Events->value])]
    #[SerializedPath('[entityId]')]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Groups([IndexNames::Events->value])]
    private ?string $title = null;

    #[ORM\Column(length: self::EXCERPT_MAX_LENGTH, nullable: true)]
    #[Groups([IndexNames::Events->value])]
    private ?string $excerpt = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Groups([IndexNames::Events->value])]
    private ?string $description = null;

    #[ORM\Column(length: 2048, nullable: true)]
    #[Groups([IndexNames::Events->value])]
    private ?string $url = null;

    #[ORM\Column(length: 2048, nullable: true)]
    #[Groups([IndexNames::Events->value])]
    #[SerializedPath('[ticketUrl]')]
    private ?string $ticketUrl = null;

    #[ORM\Column]
    #[Groups([IndexNames::Events->value])]
    #[SerializedPath('[publicAccess]')]
    private bool $publicAccess = true;

    #[ORM\ManyToOne(cascade: ['persist'], inversedBy: 'events')]
    #[Groups([IndexNames::Events->value])]
    #[SerializedPath('[organizer]')]
    #[Assert\NotNull]
    private ?Organization $organization = null;

    #[ORM\ManyToMany(targetEntity: Organization::class, inversedBy: 'partnerEvents', cascade: ['persist'])]
    #[Groups([IndexNames::Events->value])]
    #[SerializedPath('[partners]')]
    private Collection $partners;

    #[ORM\ManyToOne(inversedBy: 'events')]
    private ?Feed $feed = null;

    #[ORM\OneToOne(mappedBy: 'event', cascade: ['persist', 'remove'])]
    private ?FeedItem $feedItem = null;

    #[ORM\OneToMany(targetEntity: Occurrence::class, mappedBy: 'event', cascade: ['persist'], orphanRemoval: true)]
    #[Groups([IndexNames::Events->value])]
    private Collection $occurrences;

    #[ORM\OneToMany(targetEntity: DailyOccurrence::class, mappedBy: 'event', cascade: ['persist'], orphanRemoval: true)]
    #[Groups([IndexNames::Events->value])]
    private Collection $dailyOccurrences;

    #[ORM\ManyToMany(targetEntity: Tag::class, inversedBy: 'events', cascade: ['persist'])]
    #[Groups([IndexNames::Events->value])]
    private Collection $tags;

    #[ORM\ManyToOne(inversedBy: 'events')]
    private ?Location $location = null;

    #[ORM\OneToOne(inversedBy: 'event', cascade: ['persist', 'remove'])]
    #[Groups([IndexNames::Events->value])]
    #[SerializedPath('[imageUrls]')]
    private ?Image $image = null;

    #[Timestampable(on: 'create')]
    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    #[Groups([IndexNames::Events->value])]
    #[SerializedPath('[created]')]
    protected $createdAt;

    #[Timestampable(on: 'update')]
    #[ORM\Column(type: Types::DATETIME_MUTABLE)]
    #[Groups([IndexNames::Events->value])]
    #[SerializedPath('[updated]')]
    protected $updatedAt;

    public function __construct()
    {
        $this->occurrences = new ArrayCollection();
        $this->dailyOccurrences = new ArrayCollection();
        $this->tags = new ArrayCollection();
        $this->partners = new ArrayCollection();
    }

    public function __toString(): string
    {
        return sprintf('%s (%d)', $this->title ?? '', $this->id ?? -1);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function getExcerpt(): ?string
    {
        return $this->excerpt;
    }

    public function setExcerpt(?string $excerpt): static
    {
        if (null !== $excerpt) {
            $excerpt = mb_substr($excerpt, 0, 255);
        }

        $this->excerpt = $excerpt;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getUrl(): ?string
    {
        return $this->url;
    }

    public function setUrl(?string $url): static
    {
        $this->url = $url;

        return $this;
    }

    public function getTicketUrl(): ?string
    {
        return $this->ticketUrl;
    }

    public function setTicketUrl(?string $ticketUrl): static
    {
        $this->ticketUrl = $ticketUrl;

        return $this;
    }

    public function hasPublicAccess(): ?bool
    {
        return $this->publicAccess;
    }

    public function setPublicAccess(bool $publicAccess): static
    {
        $this->publicAccess = $publicAccess;

        return $this;
    }

    public function getOrganization(): ?Organization
    {
        return $this->organization;
    }

    public function setOrganization(?Organization $organization): static
    {
        $this->organization = $organization;

        return $this;
    }

    public function getFeed(): ?Feed
    {
        return $this->feed;
    }

    public function setFeed(?Feed $feed): static
    {
        $this->feed = $feed;

        return $this;
    }

    /**
     * @return Collection<int, Occurrence>
     */
    public function getOccurrences(): Collection
    {
        return $this->occurrences;
    }

    /**
     * Get the lowest start of the occurrences (for display in the admin only).
     */
    public function getFirstOccurrenceStart(): ?\DateTimeImmutable
    {
        $starts = array_filter($this->occurrences->map(static fn (Occurrence $o): ?\DateTimeImmutable => $o->getStart())->toArray());

        return [] === $starts ? null : min($starts);
    }

    /**
     * Get the highest end of the occurrences (for display in the admin only).
     */
    public function getLastOccurrenceEnd(): ?\DateTimeImmutable
    {
        $ends = array_filter($this->occurrences->map(static fn (Occurrence $o): ?\DateTimeImmutable => $o->getEnd())->toArray());

        return [] === $ends ? null : max($ends);
    }

    public function addOccurrence(Occurrence $occurrence): static
    {
        if (!$this->occurrences->contains($occurrence)) {
            $this->occurrences->add($occurrence);
            $occurrence->setEvent($this);
        }

        return $this;
    }

    public function removeOccurrence(Occurrence $occurrence): static
    {
        // set the owning side to null (unless already changed)
        if ($this->occurrences->removeElement($occurrence) && $occurrence->getEvent() === $this) {
            $occurrence->setEvent(null);
        }

        return $this;
    }

    /**
     * @return Collection<int, DailyOccurrence>
     */
    public function getDailyOccurrences(): Collection
    {
        return $this->dailyOccurrences;
    }

    public function addDailyOccurrence(DailyOccurrence $dailyOccurrence): static
    {
        if (!$this->dailyOccurrences->contains($dailyOccurrence)) {
            $this->dailyOccurrences->add($dailyOccurrence);
            $dailyOccurrence->setEvent($this);
        }

        return $this;
    }

    public function removeDailyOccurrence(DailyOccurrence $dailyOccurrence): static
    {
        // set the owning side to null (unless already changed)
        if ($this->dailyOccurrences->removeElement($dailyOccurrence) && $dailyOccurrence->getEvent() === $this) {
            $dailyOccurrence->setEvent(null);
        }

        return $this;
    }

    /**
     * @return Collection<int, Tag>
     */
    public function getTags(): Collection
    {
        return $this->tags;
    }

    public function addTag(Tag $tag): static
    {
        if (!$this->tags->contains($tag)) {
            $this->tags->add($tag);
        }

        return $this;
    }

    public function removeTag(Tag $tag): static
    {
        $this->tags->removeElement($tag);

        return $this;
    }

    public function getLocation(): ?Location
    {
        return $this->location;
    }

    public function setLocation(?Location $location): static
    {
        $this->location = $location;

        return $this;
    }

    public function getImage(): ?Image
    {
        return $this->image;
    }

    public function setImage(?Image $image): static
    {
        $this->image = $image;

        return $this;
    }

    /**
     * @return Collection<int, Organization>
     */
    public function getPartners(): Collection
    {
        return $this->partners;
    }

    public function addPartner(Organization $partner): static
    {
        if (!$this->partners->contains($partner)) {
            $this->partners->add($partner);
        }

        return $this;
    }

    public function removePartner(Organization $partner): static
    {
        $this->partners->removeElement($partner);

        return $this;
    }

    public function getFeedItem(): ?FeedItem
    {
        return $this->feedItem;
    }

    public function setFeedItem(?FeedItem $feedItem): static
    {
        // unset the owning side of the relation if necessary
        if (!$feedItem instanceof FeedItem && $this->feedItem instanceof FeedItem) {
            $this->feedItem->setEvent(null);
        }

        // set the owning side of the relation if necessary
        if ($feedItem instanceof FeedItem && $feedItem->getEvent() !== $this) {
            $feedItem->setEvent($this);
        }

        $this->feedItem = $feedItem;

        return $this;
    }
}
