# hgabka/search-bundle

Full text search for Symfony with interchangeable engines.

**Work in progress:** the bundle has the document, the query and the engine interface, but no engine yet,
so it cannot be used in a project (the build of the container stops).

## Configuration

```yaml
hgabka_search:
    engine: database # the name of the engine
```

An engine of a project implements `Hgabka\SearchBundle\Engine\SearchEngineInterface`; with autoconfiguration
it is registered under the name `getName()` returns.
