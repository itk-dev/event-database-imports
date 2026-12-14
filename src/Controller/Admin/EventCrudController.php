<?php

namespace App\Controller\Admin;

use App\EasyAdmin\Filter\HasOrganizationFilter;
use App\Entity\Event;
use App\Entity\Feed;
use App\Entity\Image;
use App\Entity\Occurrence;
use App\Entity\Organization;
use App\Repository\EventRepository;
use App\Service\ImageServiceInterface;
use App\Types\UserRoles;
use Doctrine\Common\Collections\Order;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FieldCollection;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Asset;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Config\KeyValueStore;
use EasyCorp\Bundle\EasyAdminBundle\Config\Option\EA;
use EasyCorp\Bundle\EasyAdminBundle\Dto\AssetDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\AssetsDto;
use EasyCorp\Bundle\EasyAdminBundle\Field\ArrayField;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\CollectionField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\FormField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ImageField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextEditorField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Field\UrlField;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use Symfony\Component\Translation\TranslatableMessage;

class EventCrudController extends AbstractBaseCrudController
{
    public const string ACTION_DUPLICATE = 'duplicate';

    public function __construct(
        private readonly ImageServiceInterface $imageService,
        private readonly EventRepository $eventRepository,
    ) {
    }

    #[\Override]
    public static function getEntityFqcn(): string
    {
        return Event::class;
    }

    #[\Override]
    public function createEntity(string $entityFqcn): Event
    {
        $event = new Event();

        if (!$this->isGranted(UserRoles::ROLE_EDITOR->value)) {
            $userOrganizations = $this->getUser()->getOrganizations();
            if (1 === $userOrganizations->count()) {
                $event->setOrganization($userOrganizations->first());
            }
        }

        $sourceId = $this->getContext()?->getRequest()->query->getInt(self::ACTION_DUPLICATE);
        $source = $sourceId > 0 ? $this->eventRepository->find($sourceId) : null;
        if ($source instanceof Event && !$source->getFeed() instanceof Feed) {
            $this->copyEvent($source, $event);
        }

        return $event;
    }

    /**
     * Copy the content of an event into a new event. The copy is not persisted and no files are copied here.
     *
     * The copy is saved through the usual "new" form. EasyAdminSubscriber copies the image file on persist.
     */
    private function copyEvent(Event $source, Event $copy): void
    {
        $copy->setTitle(mb_substr('Kopi: '.$source->getTitle(), 0, 255))
            ->setExcerpt($source->getExcerpt())
            ->setDescription($source->getDescription())
            ->setUrl($source->getUrl())
            ->setTicketUrl($source->getTicketUrl())
            ->setPublicAccess((bool) $source->hasPublicAccess())
            ->setLocation($source->getLocation());

        $organization = $source->getOrganization();
        if ($this->isGranted(UserRoles::ROLE_EDITOR->value) || ($organization instanceof Organization && $this->getUser()->getOrganizations()->contains($organization))) {
            $copy->setOrganization($organization);
        }

        foreach ($source->getPartners() as $partner) {
            $copy->addPartner($partner);
        }
        foreach ($source->getTags() as $tag) {
            $copy->addTag($tag);
        }

        foreach ($source->getOccurrences() as $occurrence) {
            $newOccurrence = new Occurrence()
                ->setTicketPriceRange($occurrence->getTicketPriceRange())
                ->setRoom($occurrence->getRoom())
                ->setStatus($occurrence->getStatus());
            if (null !== $occurrence->getStart()) {
                $newOccurrence->setStart($occurrence->getStart());
            }
            if (null !== $occurrence->getEnd()) {
                $newOccurrence->setEnd($occurrence->getEnd());
            }
            $copy->addOccurrence($newOccurrence);
        }

        $image = $source->getImage();
        if ($image instanceof Image && null !== $image->getLocal()) {
            // The copy shows the file of the source. It gets its own file when it is saved.
            $newImage = new Image()
                ->setLocal($image->getLocal())
                ->setSource((string) $image->getSource());
            if (null !== $image->getTitle()) {
                $newImage->setTitle($image->getTitle());
            }
            $copy->setImage($newImage);
        }
    }

    #[\Override]
    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setDefaultSort(['id' => Order::Descending->value])
            ->showEntityActionsInlined()
            ->setPageTitle('edit', new TranslatableMessage('admin.event.edit.title'))
            ->setPageTitle('index', new TranslatableMessage('admin.event.index.title'))
            ->setPageTitle('detail', new TranslatableMessage('admin.event.edit.title'));
    }

    #[\Override]
    public function configureActions(Actions $actions): Actions
    {
        $actions = parent::configureActions($actions);

        if (!$this->isGranted(UserRoles::ROLE_ORGANIZATION_EDITOR->value)) {
            $actions->remove(Crud::PAGE_INDEX, Action::NEW);
        }

        // EventVoter decides if the user can copy the event (the same rules as for edit).
        $duplicate = Action::new(self::ACTION_DUPLICATE, new TranslatableMessage('admin.event.action.duplicate'), 'fa fa-copy')
            // static::class keeps the user in "my events" when the action is used there.
            ->linkToUrl(fn (Event $event): string => $this->container->get(AdminUrlGeneratorInterface::class)
                ->setController(static::class)
                ->setAction(Action::NEW)
                ->unset(EA::ENTITY_ID)
                ->set(self::ACTION_DUPLICATE, $event->getId())
                ->generateUrl())
            ->displayIf(static fn (Event $event): bool => !$event->getFeed() instanceof Feed);

        return $actions
            ->add(Crud::PAGE_INDEX, $duplicate)
            ->add(Crud::PAGE_DETAIL, $duplicate)
            ->add(Crud::PAGE_EDIT, $duplicate);
    }

    #[\Override]
    public function configureFields(string $pageName): iterable
    {
        yield FormField::addFieldset('Basic information')
            ->setLabel(new TranslatableMessage('admin.event.basic.headline'));
        yield IdField::new('id')
            ->setLabel(new TranslatableMessage('admin.event.id'))
            ->setDisabled()
            ->hideWhenCreating();
        yield TextField::new('title')
            ->setLabel(new TranslatableMessage('admin.event.title'));
        yield TextareaField::new('excerpt')
            ->setLabel(new TranslatableMessage('admin.event.basic.excerpt'))
            ->setMaxLength(Event::EXCERPT_MAX_LENGTH)
            ->hideOnIndex();
        yield TextEditorField::new('description')
            ->setLabel(new TranslatableMessage('admin.event.basic.description'))
            ->hideOnDetail()
            ->hideOnIndex();
        yield TextareaField::new('description')
            ->setLabel(new TranslatableMessage('admin.event.basic.description'))
            ->renderAsHtml()
            ->hideOnIndex()
            ->hideOnForm();

        // Image / Detail view
        yield ImageField::new('image')
            ->setLabel(new TranslatableMessage('admin.event.admin.image.local'))
            ->formatValue(function ($value) {
                $local = $value?->getLocal();
                $transformed = null === $local ? null : $this->imageService->getTransformedImageUrls($local);

                return $transformed['large'] ?? null;
            })
            ->hideOnIndex()->hideOnForm();

        // Image / Form view
        // @see self::getFieldAssets()
        yield AssociationField::new('image')
            ->setLabel(new TranslatableMessage('admin.event.basic.image'))
            ->hideOnIndex()
            ->renderAsEmbeddedForm(EmbedImageController::class);
        yield AssociationField::new('tags')
            ->setLabel(new TranslatableMessage('admin.event.basic.tags'))
            ->hideOnDetail();
        yield ArrayField::new('tags')
            ->setLabel(new TranslatableMessage('admin.event.basic.tags'))
            ->onlyOnDetail();

        yield FormField::addFieldset('Occurrences')
            ->setLabel(new TranslatableMessage('admin.event.occurrences'));
        yield CollectionField::new('occurrences')
            ->setLabel(new TranslatableMessage('admin.event.occurrences'))
            ->hideOnIndex()
            ->renderExpanded(false)
            ->useEntryCrudForm();

        yield FormField::addFieldset('Location information')
            ->setLabel(new TranslatableMessage('admin.event.location.headline'));
        yield UrlField::new('url')
            ->setLabel(new TranslatableMessage('admin.event.location.url'))
            ->hideOnIndex();
        yield UrlField::new('ticketUrl')
            ->setLabel(new TranslatableMessage('admin.event.location.ticketUrl'))
            ->hideOnIndex();
        yield AssociationField::new('location')
            ->setLabel(new TranslatableMessage('admin.event.location.location'));

        yield FormField::addFieldset('Organizer information')
            ->setLabel(new TranslatableMessage('admin.event.organizer.headline'));

        $organizationField = AssociationField::new('organization')
            ->setLabel(new TranslatableMessage('admin.event.edited.organization'))
            // We assume at least one organization exist for non-editor users
            // (cf. editor stuff below).
            ->setRequired(true)
            ->setFormTypeOption('placeholder', new TranslatableMessage('admin.event.organizer.placeholder'));
        // Limit organization choices for non-editors to the organizations the user is a member of.
        if (!$this->isGranted(UserRoles::ROLE_EDITOR->value)) {
            $userOrganizations = $this->getUser()->getOrganizations();
            $organizationField
                ->setFormTypeOption('choices', $userOrganizations)
                // Disable the field if the user only has one organization as we set default value in createEntity()
                ->setDisabled(1 === $userOrganizations->count());
        }
        yield $organizationField;

        yield AssociationField::new('partners')
            ->setLabel(new TranslatableMessage('admin.event.edited.partners'))
            ->hideOnDetail();
        yield ArrayField::new('partners')
            ->setLabel(new TranslatableMessage('admin.event.edited.partners'))
            ->onlyOnDetail();

        yield FormField::addFieldset('Edited')
            ->setLabel(new TranslatableMessage('admin.event.edited.headline'))
            ->hideWhenCreating();

        $event = $this->getContext()?->getEntity()?->getInstance();
        if (!$event instanceof Event || $event->getFeed() instanceof Feed) {
            yield AssociationField::new('feed')
                ->setLabel(new TranslatableMessage('admin.event.edited.feed'))
                ->hideOnForm()
                ->hideOnIndex();
        }

        yield TextField::new('createdBy')
            ->setLabel(new TranslatableMessage('admin.event.edited.created_by'))
            ->setDisabled()
            ->hideWhenCreating();
        yield TextField::new('updatedBy')
            ->setLabel(new TranslatableMessage('admin.event.edited.updated_by'))
            ->setDisabled()
            ->hideWhenCreating();

        yield DateTimeField::new('createdAt')
            ->setLabel(new TranslatableMessage('admin.event.edited.created'))
            ->setDisabled()
            ->hideWhenCreating();
        yield DateTimeField::new('updatedAt')
            ->setLabel(new TranslatableMessage('admin.event.edited.updated'))
            ->setDisabled()
            ->hideWhenCreating();
    }

    #[\Override]
    public function configureFilters(Filters $filters): Filters
    {
        if ($this->isGranted(UserRoles::ROLE_EDITOR->value)) {
            $filters
                ->add('feed')
                ->add(HasOrganizationFilter::new('organization', new TranslatableMessage('admin.event.filter.has_organization')));
        }

        // 'organization' filter has additional config when added in MyEventCrudController
        $filters->add('organization');

        return $this->configureBaseFilters($filters);
    }

    protected function configureBaseFilters(Filters $filters): Filters
    {
        return $filters
            ->add('id')
            ->add('partners')
            ->add('location')
            ->add('tags')
            ->add('title')
            ->add('url')
            ->add('ticketUrl');
    }

    /**
     * Override parent to add image and upload fields from "EmbedImageController".
     *
     * EasyAdmin dynamically adds the relevant js assets to the html head section
     * for the fields on the page. However, when using "renderAsEmbeddedForm", js
     * for the fields in that controller is not added, so we have to that manually.
     */
    #[\Override]
    protected function getFieldAssets(FieldCollection $fieldDtos): AssetsDto
    {
        $fieldAssetsDto = parent::getFieldAssets($fieldDtos);

        // EmbedImageController is only used on "edit" and "new"
        $currentPageName = $this->getContext()?->getCrud()?->getCurrentPage();
        if (Crud::PAGE_EDIT === $currentPageName || Crud::PAGE_NEW === $currentPageName) {
            $imageAssetDto = $this->createAssetDto('field-image.js');
            $uploadAssetDto = $this->createAssetDto('field-file-upload.js');

            $fieldAssetsDto->addJsAsset($imageAssetDto);
            $fieldAssetsDto->addJsAsset($uploadAssetDto);
        }

        return $fieldAssetsDto;
    }

    private function createAssetDto(string $value): AssetDto
    {
        $assetDto = Asset::new($value)->getAsDto();
        $assetDto->setPackageName('easyadmin.assets.package');
        $assetDto->setLoadedOn(KeyValueStore::new([Crud::PAGE_NEW => Crud::PAGE_NEW, Crud::PAGE_EDIT => Crud::PAGE_EDIT]));

        return $assetDto;
    }
}
