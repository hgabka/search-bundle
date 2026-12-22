# hgabka/search-bundle

Full text search for Symfony with interchangeable engines.

**Work in progress:** the `database` engine works, the indexing of the pages and the frontend are not there yet.

## Database engine

MySQL 8 or MariaDB (FULLTEXT), no search server. Its tables (`hg_search_document`, `hg_search_facet`) are
part of the Doctrine schema of the project: generate a migration after installing the bundle.

Every word of the term has to be found as the beginning of a word, without case and accents. There is no
stemming. Short words and stopwords are found anywhere in the text.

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
