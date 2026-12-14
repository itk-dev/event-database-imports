<?php

namespace App\EasyAdmin\Filter;

use App\Entity\Occurrence;
use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Filter\FilterInterface;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\FieldDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\FilterDataDto;
use EasyCorp\Bundle\EasyAdminBundle\Filter\FilterTrait;
use EasyCorp\Bundle\EasyAdminBundle\Form\Filter\Type\DateTimeFilterType;
use EasyCorp\Bundle\EasyAdminBundle\Form\Type\ComparisonType;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * Filter events on the start of their occurrences.
 *
 * An event matches when one or more of its occurrences start in the given
 * range. The EXISTS subquery keeps one row for each event.
 */
final class OccurrenceStartFilter implements FilterInterface
{
    use FilterTrait;

    /**
     * @param TranslatableInterface|string|false|null $label
     */
    public static function new(string $propertyName, $label = null): self
    {
        return new self()
            ->setFilterFqcn(self::class)
            ->setProperty($propertyName)
            ->setLabel($label)
            ->setFormType(DateTimeFilterType::class)
            ->setFormTypeOption('translation_domain', 'EasyAdminBundle');
    }

    public function apply(QueryBuilder $queryBuilder, FilterDataDto $filterDataDto, ?FieldDto $fieldDto, EntityDto $entityDto): void
    {
        $alias = $filterDataDto->getEntityAlias();
        $parameterName = $filterDataDto->getParameterName();
        $parameter2Name = $filterDataDto->getParameter2Name();
        $comparison = $filterDataDto->getComparison();
        $occurrenceAlias = 'ea_occurrence_start_'.$parameterName;

        if (ComparisonType::BETWEEN === $comparison) {
            $condition = sprintf('%s.start BETWEEN :%s AND :%s', $occurrenceAlias, $parameterName, $parameter2Name);
            $queryBuilder
                ->setParameter($parameterName, $filterDataDto->getValue())
                ->setParameter($parameter2Name, $filterDataDto->getValue2());
        } else {
            $condition = sprintf('%s.start %s :%s', $occurrenceAlias, $comparison, $parameterName);
            $queryBuilder->setParameter($parameterName, $filterDataDto->getValue());
        }

        $queryBuilder->andWhere(sprintf(
            'EXISTS (SELECT %2$s.id FROM %1$s %2$s WHERE %2$s.event = %3$s AND %4$s)',
            Occurrence::class,
            $occurrenceAlias,
            $alias,
            $condition,
        ));
    }
}
