<?php

namespace App\Controller\Admin;

use App\EasyAdmin\Filter\HasOrganizationFilter;
use App\Entity\Event;
use App\Entity\Feed;
use App\Entity\Occurrence;
use App\Entity\Organization;
use App\Service\ImageServiceInterface;
use App\Types\UserRoles;
use Doctrine\Common\Collections\Order;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FieldCollection;
use EasyCorp\Bundle\EasyAdminBundle\Collection\FilterCollection;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Asset;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Config\KeyValueStore;
use EasyCorp\Bundle\EasyAdminBundle\Dto\AssetDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\AssetsDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\SearchDto;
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
use Symfony\Component\Translation\TranslatableMessage;

class EventCrudController extends AbstractBaseCrudController
{
    private const array OCCURRENCE_SORT_DQL = [
        'firstOccurrenceStart' => 'SELECT COALESCE(MIN(sort_o1.start), :sort_null) FROM '.Occurrence::class.' sort_o1 WHERE sort_o1.event = entity',
        'lastOccurrenceEnd' => 'SELECT COALESCE(MAX(sort_o2.end), :sort_null) FROM '.Occurrence::class.' sort_o2 WHERE sort_o2.event = entity',
    ];

    public function __construct(
        private readonly ImageServiceInterface $imageService,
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

        return $event;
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

        return $actions;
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
        yield DateTimeField::new('firstOccurrenceStart')
            ->setLabel(new TranslatableMessage('admin.event.first_occurrence'))
            ->onlyOnIndex()
            ->setSortable(true);
        yield DateTimeField::new('lastOccurrenceEnd')
            ->setLabel(new TranslatableMessage('admin.event.last_occurrence'))
            ->onlyOnIndex()
            ->setSortable(true);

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

    /**
     * Sort by the first or last occurrence in the database query.
     *
     * EasyAdmin ignores sort keys that are not Doctrine fields, thus we add
     * the sort for these keys here.
     */
    #[\Override]
    public function createIndexQueryBuilder(SearchDto $searchDto, EntityDto $entityDto, FieldCollection $fields, FilterCollection $filters): QueryBuilder
    {
        $qb = parent::createIndexQueryBuilder($searchDto, $entityDto, $fields, $filters);

        foreach ($searchDto->getCustomSort() as $property => $order) {
            $dql = self::OCCURRENCE_SORT_DQL[$property] ?? null;
            if (null === $dql) {
                continue;
            }
            // The sort order comes from the URL. Allow only ASC or DESC.
            $order = 'DESC' === strtoupper($order) ? 'DESC' : 'ASC';

            $alias = 'sort_'.$property;
            // Events must have occurrences. If an event has none, put it last.
            // MariaDB has no "NULLS LAST", thus we use a date that sorts last.
            $nullDate = 'DESC' === $order ? '0001-01-01 00:00:00' : '9999-12-31 23:59:59';
            // Put this sort before the default sort ('id') that EasyAdmin adds.
            $orderBy = $qb->getDQLPart('orderBy');
            $qb->addSelect(sprintf('(%s) AS HIDDEN %s', $dql, $alias))
                ->setParameter('sort_null', $nullDate)
                ->orderBy($alias, $order);
            foreach ($orderBy as $part) {
                $qb->addOrderBy($part);
            }
        }

        return $qb;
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
