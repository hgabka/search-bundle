<?php

namespace Hgabka\SearchBundle\Node\Page;

use Hgabka\NodeBundle\Controller\SlugActionInterface;
use Hgabka\NodeBundle\Entity\AbstractPage;
use Hgabka\SearchBundle\Controller\SearchPageController;
use Hgabka\SearchBundle\Extraction\IndexableInterface;

/**
 * The base of the search page of a project: a concrete entity of the project extends it, so the editor
 * puts it in the page tree and gives it its title and url in every language. It is not searched itself.
 */
abstract class AbstractSearchPage extends AbstractPage implements SlugActionInterface, IndexableInterface
{
    public function getControllerAction(): string
    {
        return SearchPageController::class . '::service';
    }

    public function isSearchable(): bool
    {
        return false;
    }

    /**
     * @return array<array<string, mixed>>
     */
    public function getPossibleChildTypes(): array
    {
        return [];
    }

    public function getDefaultView(): string
    {
        return '@HgabkaSearch/search/page.html.twig';
    }
}
