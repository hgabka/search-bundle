# hgabka/search-bundle

Full text search for Symfony with interchangeable engines.

**Work in progress:** the `database` and `solr` engines, the indexing of the pages and the search page work; facets and
autocomplete are not on the frontend yet.

## Pages

With the node bundle every online page a visitor who is not logged in can see is a document per language,
with its page parts. A change of a page (publishing, unpublishing, moving, deleting, the editor) sends a
`ReindexNode` message when the request or the command is over. To index in the background:

```yaml
framework:
    messenger:
        routing:
            'Hgabka\SearchBundle\Node\ReindexNode': async
```

Rebuild everything (also after installing, and after changes that save no page, e.g. of the permissions or
of a renamed term):

```bash
bin/console hgabka:search:reindex [--source=node] [--lang=hu]
```

```yaml
hgabka_search:
    node:
        excluded_pages: [App\Entity\Pages\ContactPage]
```

Other things (products, ...) implement `SearchSourceInterface`.

## What a visitor can type

Every word has to be found. `OR`, `VAGY` (in capitals) or `|` between two words: one of them is enough
(`symfony 6 OR 7` is "symfony" and ("6" or "7")).

## Search page

A page of the tree that searches. The project has the entity (and its migration), and allows it as a child type:

```php
#[ORM\Entity]
#[ORM\Table(name: 'app_search_pages')]
class SearchPage extends AbstractSearchPage
{
    public function getDefaultView(): string
    {
        return 'Pages/SearchPage/view.html.twig'; // in the layout of the project
    }
}
```

The view includes `@HgabkaSearch/search/_form.html.twig` (with `action` when it is on another page) and
`@HgabkaSearch/search/_results.html.twig`. Without `getDefaultView()` a plain, unstyled page is shown.
`hgabka_search.node.page_size` is the number of hits on a page. In your own code use `SearchService`.

## Database engine

MySQL 8 or MariaDB (FULLTEXT), no search server. Its tables (`hg_search_document`, `hg_search_facet`) are
part of the Doctrine schema of the project: generate a migration after installing the bundle.

Every word of the term has to be found as the beginning of a word, without case and accents. There is no
stemming. Short words and stopwords are found anywhere in the text.

## Solr engine

Solr 9, with the configset of the bundle. Besides the beginnings of words it finds Hungarian and English
words stemmed, and Solr marks the hits.

```bash
composer require solarium/solarium
bin/console hgabka:search:solr:configset /tmp/hgabka_search
# on the server of Solr, as its user
solr create -c hgabka_search -d /tmp/hgabka_search
bin/console hgabka:search:reindex
```

```yaml
hgabka_search:
    engine: solr
    solr:
        dsn: '%env(SOLR_DSN)%' # http://localhost:8983
        core: hgabka_search
        timeout: 5
```

Solr has no access control by default: let it listen on localhost only. After an update of the bundle that
changes the schema, copy the configset over the one of the core (`--force`), reload the core and reindex.
A development instance with ddev, `.ddev/docker-compose.solr.yaml` (run the configset command with `solr`
as the directory first):

```yaml
services:
  solr:
    container_name: ddev-${DDEV_SITENAME}-solr
    image: solr:9
    expose: ["8983"]
    labels:
      com.ddev.site-name: ${DDEV_SITENAME}
      com.ddev.approot: $DDEV_APPROOT
    volumes:
      - ../solr:/configset:ro
    command: solr-precreate hgabka_search /configset
```

## What is searched

Without attributes: the string and text fields of an entity, HTML as the text a reader sees. Fields with
technical names (`type`, `size`, `slug`, `...Url`, ...), identifiers and values that are only an address are
left out. `title` and `name` count as the title.

```php
#[Searchable(SearchWeight::Title)]   // also on a public method
private string $heading;

#[SearchFacet('tag')]                // filter and count by it
private Collection $tags;

#[NotSearchable]                     // left out of the automatic fields
private ?string $note;
```

With at least one `#[Searchable]` in the class only the marked members are searched. An entity can also
implement `IndexableInterface` (leave it out) or `SearchContentProviderInterface` (add more), and a
`FacetValueResolverInterface` service tells the facet value of a related object.

## Configuration

```yaml
hgabka_search:
    engine: database # the name of the engine
    database:
        connection: default # the Doctrine connection
```

An engine of a project implements `Hgabka\SearchBundle\Engine\SearchEngineInterface`; with autoconfiguration
it is registered under the name `getName()` returns.

## Tests

The tests of the database engine need a database whose search tables they may drop:

```bash
SEARCH_TEST_DATABASE_URL=pdo-mysql://db:db@db:3306/db vendor/bin/phpunit
```

Those of the Solr engine need a core made of `solr/configset`, its documents are removed:

```bash
SEARCH_TEST_SOLR_URL=http://solr:8983 vendor/bin/phpunit   # the core "test"
```
