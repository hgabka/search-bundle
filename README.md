# hgabka/search-bundle

Full text search for Symfony with interchangeable engines.

**Work in progress:** the `database` engine and the indexing of the pages work, the frontend is not there yet.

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

## Database engine

MySQL 8 or MariaDB (FULLTEXT), no search server. Its tables (`hg_search_document`, `hg_search_facet`) are
part of the Doctrine schema of the project: generate a migration after installing the bundle.

Every word of the term has to be found as the beginning of a word, without case and accents. There is no
stemming. Short words and stopwords are found anywhere in the text.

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
