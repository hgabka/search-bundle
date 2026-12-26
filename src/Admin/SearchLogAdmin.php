<?php

namespace Hgabka\SearchBundle\Admin;

use Hgabka\SearchBundle\Entity\SearchLog;
use LogicException;
use Sonata\AdminBundle\Admin\AbstractAdmin;
use Sonata\AdminBundle\Datagrid\DatagridInterface;
use Sonata\AdminBundle\Datagrid\DatagridMapper;
use Sonata\AdminBundle\Datagrid\ListMapper;
use Sonata\AdminBundle\Datagrid\ProxyQueryInterface;
use Sonata\AdminBundle\Filter\Model\FilterData;
use Sonata\AdminBundle\Route\RouteCollectionInterface;
use Sonata\DoctrineORMAdminBundle\Datagrid\ProxyQueryInterface as ORMProxyQueryInterface;
use Sonata\DoctrineORMAdminBundle\Filter\CallbackFilter;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;

/**
 * What the visitors search, the most frequent first; a filter shows what found nothing.
 *
 * @extends AbstractAdmin<SearchLog>
 */
class SearchLogAdmin extends AbstractAdmin
{
    protected function configureRoutes(RouteCollectionInterface $collection): void
    {
        $collection->remove('create')->remove('edit')->remove('show')->remove('export');
    }

    protected function configureDefaultSortValues(array &$sortValues): void
    {
        $sortValues[DatagridInterface::SORT_BY] = 'searches';
        $sortValues[DatagridInterface::SORT_ORDER] = 'DESC';
    }

    /**
     * @throws LogicException
     */
    protected function configureListFields(ListMapper $list): void
    {
        $list
            ->add('term', null, ['label' => 'log.term'])
            ->add('lang', null, ['label' => 'log.lang'])
            ->add('searches', null, ['label' => 'log.searches'])
            ->add('results', null, ['label' => 'log.results'])
            ->add('lastSearchedAt', null, ['label' => 'log.last_searched', 'format' => 'Y-m-d H:i'])
            ->add(ListMapper::NAME_ACTIONS, null, ['actions' => ['delete' => []]])
        ;
    }

    /**
     * @throws LogicException
     */
    protected function configureDatagridFilters(DatagridMapper $filter): void
    {
        $filter
            ->add('term', null, ['label' => 'log.term'])
            ->add('lang', null, ['label' => 'log.lang'])
            ->add('nothing', CallbackFilter::class, [
                'label' => 'log.nothing_found',
                'field_type' => CheckboxType::class,
                'callback' => static function (ProxyQueryInterface $query, string $alias, string $field, FilterData $data): bool {
                    if (!$query instanceof ORMProxyQueryInterface || !$data->hasValue() || !$data->getValue()) {
                        return false;
                    }
                    $query->getQueryBuilder()->andWhere($alias . '.results = 0');

                    return true;
                },
            ])
        ;
    }
}
