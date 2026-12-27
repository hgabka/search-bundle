# hgabka/search-bundle

Teljes szöveges keresés Symfony-hoz, cserélhető motorokkal.

**Állapot: készül.** Működik a `database`, `solr`, `elasticsearch`, `opensearch` és `meilisearch` motor, az oldalak és a saját
entitások indexelése, valamint a keresőoldal; az automatikus kiegészítés még nincs a frontenden.

## Telepítés

```bash
composer require hgabka/search-bundle
```

A `config/bundles.php`-ba a `Hgabka\SearchBundle\HgabkaSearchBundle` kerül. Az alapértelmezett `database` motor
táblái migrációt igényelnek, utána: `bin/console hgabka:search:reindex`. Más motort a
[konfigurációban](#konfiguráció) és a motor szakaszában leírtak szerint.

## Oldalak

A node bundle-lel minden online oldal, amelyet egy be nem jelentkezett látogató is lát, nyelvenként egy
dokumentum, a pagepartjaival együtt. Az oldal változása (publikálás, visszavonás, mozgatás, törlés,
szerkesztés) egy `ReindexNode` üzenetet küld, amikor a kérés vagy a parancs véget ért. Ez alapból azonnal,
ugyanabban a folyamatban lefut; háttérbe tenni a [Háttérben indexelés](#háttérben-indexelés-messenger)
szerint lehet.

Teljes újraépítés (telepítés után is, és olyan változás után, amely nem ment oldalt, pl. jogosultságok vagy
egy elem átnevezése):

```bash
bin/console hgabka:search:reindex [--source=node] [--lang=hu]
```

```yaml
hgabka_search:
    node:
        excluded_pages: [App\Entity\Pages\ContactPage]
```

Minden más (termékek, ...) saját forrás, lásd [Saját entitások](#saját-entitások).

## Saját entitások

Valósítsd meg az `EntitySourceInterface`-t egy szolgáltatásban (autoconfigure); az osztály bármit
örökölhet. Ennyi: a `hgabka:search:reindex` ebből épít, az entitás mentése vagy törlése pedig újraírja a
dokumentumait.

```php
use App\Entity\Product;
use App\Entity\ProductTranslation;
use App\Repository\ProductRepository;
use Hgabka\SearchBundle\Document\SearchDocument;
use Hgabka\SearchBundle\Entity\RelatedEntitySourceInterface;
use Hgabka\SearchBundle\Extraction\ContentExtractor;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class ProductSearchSource implements RelatedEntitySourceInterface
{
    public function __construct(
        private ProductRepository $products,
        private ContentExtractor $extractor,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function getEntityClass(): string
    {
        return Product::class;
    }

    public function getType(): string
    {
        return 'product'; // a forrás neve is: --source=product
    }

    public function getLanguages(): array
    {
        return ['hu', 'en'];
    }

    public function findEntities(): iterable
    {
        return $this->products->createQueryBuilder('p')->getQuery()->toIterable();
    }

    public function createDocument(object $entity, string $id, string $lang): ?SearchDocument
    {
        /** @var Product $entity */
        if (!$entity->isActive()) {
            return null;
        }

        return $this->extractor->extract($entity, $lang)->toDocument(
            $id,
            $this->getType(),
            $lang,
            title: $entity->getName($lang),
            url: $this->urls->generate('product_show', ['id' => $entity->getId(), '_locale' => $lang]),
        );
    }

    // RelatedEntitySourceInterface: egy fordítás mentése újraírja a termékét
    public function entityOf(object $changed): ?object
    {
        return $changed instanceof ProductTranslation ? $changed->getTranslatable() : null;
    }
}
```

- A szövegeket a `ContentExtractor` gyűjti össze, lásd [Mire keres](#mire-keres); a `SearchDocument` kézzel is
  összerakható. Fordítható entitásnál ellenőrizd, hogy a kért nyelv szövegei kerülnek-e be.
- A `createDocument()` null-t ad, ha az entitásnak az adott nyelven nincs tartalma, vagy nem kell megtalálni
  (pl. inaktív); az `IndexableInterface`-t megvalósító entitás ezt maga is megmondhatja.
- Kapcsolt entitások nélkül elég az `EntitySourceInterface`. Az entitásnak egyetlen azonosítója legyen.
- A változások `ReindexEntity` üzenetként mennek el, amikor a kérés vagy a parancs véget ért, lásd
  [Háttérben indexelés](#háttérben-indexelés-messenger).
- Ami nem a Doctrine unit of workön megy át (DQL vagy SQL update), azt a bundle nem látja, ahogy a kapcsolt
  entitás változását sem (pl. egy kategória neve), hacsak az `entityOf()` el nem vezet tőle az entitáshoz:
  ilyenkor indexeld újra a forrást (`--source=product`).

Ami nem entitás, az a `SearchSourceInterface`-t valósítja meg, és maga hívja a motort.

## Háttérben indexelés (Messenger)

**Alapból nincs teendő.** Útvonal nélkül az üzenet azonnal lefut abban a folyamatban, amelyik a mentést
végezte (webes kérésnél a válasz elküldése után). Semmi nem kerül sorba vagy adatbázisba, worker nem kell. Ha a
keresőszerver nem elérhető, a mentés sikerül, a hiba a logba kerül, az index pedig a következő mentésig vagy
`hgabka:search:reindex`-ig elmarad.

**Mikor érdemes háttérbe tenni:**

- a keresőszerver időnként nem elérhető (külön gépen van, karbantartás): a worker újrapróbálja a sikertelen
  indexelést;
- egyszerre sok minden változik (import, tömeges publikálás), és a kérés vagy a parancs ne várjon rá;
- a szerver mod_php-val fut, vagy az indexelés érezhetően feltartja a kéréseket.

**Hogyan:** két útvonal egy transportra, és egy futó worker.

```yaml
# config/packages/messenger.yaml
framework:
    messenger:
        failure_transport: failed
        transports:
            async:
                dsn: '%env(MESSENGER_TRANSPORT_DSN)%' # pl. doctrine://default
                retry_strategy:
                    max_retries: 5
                    delay: 10000     # 10 mp, utána egyre ritkábban
                    multiplier: 4
            failed: 'doctrine://default?queue_name=failed'
        routing:
            'Hgabka\SearchBundle\Node\ReindexNode': async
            'Hgabka\SearchBundle\Entity\ReindexEntity': async
```

```bash
composer require symfony/doctrine-messenger   # ha a transport doctrine://
bin/console messenger:setup-transports        # létrehozza a tábláit (vagy migrációval)
```

> **Útvonalat csak workerrel együtt tegyél be.** Worker nélkül az üzenetek a `messenger_messages` táblában
> gyűlnek, és az index nem frissül.

A workert folyamatosan futtatni kell, pl. systemd-vel (`/etc/systemd/system/messenger-worker.service`):

```ini
[Unit]
Description=Messenger worker
After=network.target

[Service]
User=www-data
ExecStart=/usr/bin/php /var/www/projekt/current/bin/console messenger:consume async --time-limit=3600 --memory-limit=256M
Restart=always

[Install]
WantedBy=multi-user.target
```

```bash
systemctl enable --now messenger-worker
```

Deploy után a worker még a régi kóddal fut: futtasd a `bin/console messenger:stop-workers` parancsot, a
systemd újraindítja. Ami az újrapróbálások után sem sikerült:
`bin/console messenger:failed:show`, majd `messenger:failed:retry`.

## Mit írhat be a látogató

Minden szónak meg kell lennie. Két szó között `OR`, `VAGY` (nagybetűvel) vagy `|`: elég az egyik
(a `symfony 6 OR 7` jelentése: „symfony” és („6” vagy „7”)).

## Keresőoldal

A fa egy oldala, amely keres. A projekté az entitás (és a migrációja), és gyerektípusként engedélyezi:

```php
#[ORM\Entity]
#[ORM\Table(name: 'app_search_pages')]
class SearchPage extends AbstractSearchPage
{
    public function getDefaultView(): string
    {
        return 'Pages/SearchPage/view.html.twig'; // a projekt layoutjában
    }
}
```

A nézet beilleszti az `@HgabkaSearch/search/_form.html.twig` (`action`-nel, ha másik oldalon van) és az
`@HgabkaSearch/search/_results.html.twig` sablont. `getDefaultView()` nélkül egy egyszerű, stílus nélküli oldal
jelenik meg. A `hgabka_search.node.page_size` az oldalankénti találatok száma. Saját kódból a `SearchService`
használható.

### Szűrők (facetek)

A keresőoldal a találatok mellett szűrőket mutat, darabszámmal. Egy szűrőn belül bármelyik kiválasztott érték
elég, a szűrők között mindegyiknek teljesülnie kell. A választás a címben van (`?q=symfony&tags[]=api`), JavaScript
nem kell hozzá.

1. Jelöld meg az oldal (vagy entitás) mezőit:

```php
#[SearchFacet]                  // a facet neve a mező neve: "category"
private ?Term $category = null;

#[SearchFacet('technologies')]  // entitásnál a __toString() az érték
private Collection $technologies;
```

2. Sorold fel, melyek látszanak (ebben a sorrendben), majd indexelj újra:

```yaml
hgabka_search:
    node:
        facets:
            category: { label: 'search.facet.category', taxonomy: project_categories }
            technologies: { label: 'Technológia' }
```

A `label` fordítási kulcs vagy maga a szöveg. Taxonómia-elemnél az indexben a szlag van, a `taxonomy` megadásával
a látogató az elem nevét látja; más értékhez `FacetLabelResolverInterface` szolgáltatás adhat nevet. A saját
entitások facetjei is számítanak, ha ugyanaz a nevük. Stílus a projektben: `.hg-search-layout`,
`.hg-search-facets*`.

## Adatbázis motor

MySQL 8 vagy MariaDB (FULLTEXT), keresőszerver nélkül. A táblái (`hg_search_document`, `hg_search_facet`) a
projekt Doctrine sémájának részei: a bundle telepítése után generálj migrációt.

A keresett kifejezés minden szavának meg kell lennie egy szó elejeként, kis- és nagybetűtől, valamint
ékezetektől függetlenül. Szótövezés nincs. A rövid szavakat és a stopszavakat a szöveg bármely részén
megtalálja.

## Solr motor

Solr 9, a bundle configsetjével. A szavak eleje mellett a magyar és angol szavakat szótövezve is megtalálja,
a találatokat a Solr jelöli ki.

```bash
composer require solarium/solarium
bin/console hgabka:search:solr:configset /tmp/hgabka_search
# a Solr szerverén, a Solr felhasználójaként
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

A Solr-nak alapból nincs hozzáférés-védelme: csak localhoston figyeljen. Ha egy bundle-frissítés módosítja a
sémát, másold a configsetet a core-é fölé (`--force`), töltsd újra a core-t, és indexelj újra.
Fejlesztői példány ddevvel, `.ddev/docker-compose.solr.yaml` (előbb futtasd a configset parancsot `solr`
célkönyvtárral):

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

## Elasticsearch motor

Elasticsearch 9 a hivatalos klienssel. A magyar és angol szavakat szótövezi, a találatokat a szerver jelöli ki.

```bash
composer require elasticsearch/elasticsearch symfony/http-client
bin/console hgabka:search:reindex
```

```yaml
hgabka_search:
    engine: elasticsearch
    elasticsearch:
        dsn: '%env(ELASTICSEARCH_DSN)%' # https://user:password@localhost:9200
        api_key: null                   # felhasználó és jelszó helyett
        index_prefix: hgabka_search
        timeout: 5
```

Az indexek az első íráskor jönnek létre, nyelvenként egy (`<prefix>_hu-...`), a `<prefix>_hu` és `<prefix>`
alias mögött. A teljes újraindexelés (`--source` és `--lang` nélkül) új indexeket tölt fel, majd egy lépésben
átállítja az aliasokat: addig a keresések a régi tartalmat látják. Az újraépítés közben mentett oldal
hiányozhat az újból. A saját kódból, nem forrásból írt dokumentumok egy ilyen újraépítéskor elvesznek.

Fejlesztői példány ddevvel, `.ddev/docker-compose.elasticsearch.yaml`:

```yaml
services:
  elasticsearch:
    container_name: ddev-${DDEV_SITENAME}-elasticsearch
    image: docker.elastic.co/elasticsearch/elasticsearch:9.6.0
    expose: ["9200"]
    labels:
      com.ddev.site-name: ${DDEV_SITENAME}
      com.ddev.approot: $DDEV_APPROOT
    environment:
      - discovery.type=single-node
      - xpack.security.enabled=false
      - ES_JAVA_OPTS=-Xms512m -Xmx512m
```

## OpenSearch motor

Ugyanúgy működik, mint az Elasticsearch motor (azonos indexek, keresések és újraépítés), az OpenSearch
klienssel.

```bash
composer require opensearch-project/opensearch-php symfony/http-client
bin/console hgabka:search:reindex
```

```yaml
hgabka_search:
    engine: opensearch
    opensearch:
        dsn: '%env(OPENSEARCH_DSN)%' # https://user:password@localhost:9200
        index_prefix: hgabka_search
        timeout: 5
```

ddevhez a fenti Elasticsearch szolgáltatás, `image: opensearchproject/opensearch:3.10.1` értékkel, valamint
`DISABLE_SECURITY_PLUGIN=true`, `DISABLE_INSTALL_DEMO_CONFIG=true`, `OPENSEARCH_JAVA_OPTS=-Xms512m -Xmx512m`.

## Meilisearch motor

Meilisearch 1.x. Elütéstűrő: a hasonló szavakat is megtalálja (kikapcsolható). Szótövezés nincs.

```bash
composer require meilisearch/meilisearch-php symfony/http-client
bin/console hgabka:search:reindex
```

```yaml
hgabka_search:
    engine: meilisearch
    meilisearch:
        dsn: '%env(MEILISEARCH_DSN)%'         # http://localhost:7700
        api_key: '%env(MEILISEARCH_API_KEY)%' # indexeket is létrehozhasson
        index: hgabka_search
        typo_tolerance: true                  # módosítás után: hgabka:search:reindex
        max_hits: 1000                        # egy keresés legfeljebb ennyi találata
        timeout: 5
```

Minden nyelv egy indexben van. A teljes újraindexelés egy `<index>_new` indexet tölt fel, majd egy lépésben
kicseréli a kettőt; a saját kódból, nem forrásból írt dokumentumok ilyenkor elvesznek. A Meilisearch csak az
utolsó szót keresi szókezdetként, nem ismeri az `OR`-t és a dokumentum súlyát, ezért a motor külön mezőben
tárolja a szavak elejét (nagyobb index), az összevonást, a súlyozást, a faceteket és a lapozást pedig maga
végzi a legfeljebb `max_hits` találaton. A találatok száma ezért legfeljebb ennyi.

Fejlesztői példány ddevvel, `.ddev/docker-compose.meilisearch.yaml`:

```yaml
services:
  meilisearch:
    container_name: ddev-${DDEV_SITENAME}-meilisearch
    image: getmeili/meilisearch:v1.60.2
    expose: ["7700"]
    labels:
      com.ddev.site-name: ${DDEV_SITENAME}
      com.ddev.approot: $DDEV_APPROOT
    environment:
      - MEILI_MASTER_KEY=ddev-search-master-key
      - MEILI_NO_ANALYTICS=true
```

## Mire keres

Attribútumok nélkül: az entitás string és text mezőire, a HTML-re úgy, ahogy az olvasó látja. A technikai nevű
mezők (`type`, `size`, `slug`, `...Url`, ...), az azonosítók és a csak címet tartalmazó értékek kimaradnak. A
`title` és a `name` címnek számít.

```php
#[Searchable(SearchWeight::Title)]   // publikus metóduson is
private string $heading;

#[SearchFacet('tag')]                // szűrés és számlálás eszerint
private Collection $tags;

#[NotSearchable]                     // kimarad az automatikus mezők közül
private ?string $note;
```

Ha az osztályban van legalább egy `#[Searchable]`, csak a megjelölt tagokban keres. Az entitás
megvalósíthatja az `IndexableInterface`-t (kihagyás) vagy a `SearchContentProviderInterface`-t (további
tartalom), egy `FacetValueResolverInterface` szolgáltatás pedig megadja egy kapcsolt objektum facet-értékét.

## Javaslatok gépelés közben

A keresőoldal mezője gépelés közben felajánlja az első találatok címét (a `?suggest=…` kérés JSON-t ad). A szkript a bundle `public/suggest.js` fájlja (`bin/console assets:install`), függősége nincs, stílust nem hoz: a lista osztályai `hg-search-suggestions` és `hg-search-suggestions__item`, a kijelölt elemen `aria-selected="true"` van.

```yaml
hgabka_search:
    node:
        suggestions: 6   # 0: nincs
```

Máshol (pl. a fejlécben) lévő mezőnél: `{% include '@HgabkaSearch/search/_form.html.twig' with {action: <a keresőoldal url-je>, suggest: true} %}`.

## Keresési napló

Alapból ki van kapcsolva, mert táblát igényel (MySQL, MariaDB):

```yaml
hgabka_search:
    log:
        enabled: true
        retention_days: 180
        max_entries: 10000
        admin_group: hg_search.group
```

Bekapcsolás után migráció kell. Kifejezésenként és nyelvenként egy sor készül (hányszor keresték, mennyi volt utoljára a találat), a látogatóról semmi; az e-mail címet vagy hosszú számsort tartalmazó kifejezés nem kerül be. Csak a beírt keresés számít, a lapozás és a szűrés nem. Az admin listán szűrhető a találat nélküli keresés. A régi sorokat a `hgabka:search:log:cleanup` törli (cron-bundle-lel magától fut).

## Időzített pagepartok

Az indexbe csak az éppen látható pagepart kerül. A megjelenés és az eltűnés mentés nélkül történik, ezért a `hgabka:search:reindex-scheduled` parancs az utóbbi 60 percben (`--since`) átlépett időpontok oldalait újraindexeli. A cron-bundle 5 percenként futtatja; nélküle a crontabba kell felvenni.

## Bővítés a projektből

A bundle fájljait nem kell felülírni. Az események (a `Hgabka\SearchBundle\Event` névtérben, `#[AsEventListener]`-rel):

| Esemény | Mikor | Mire jó |
| --- | --- | --- |
| `SearchEvent` | keresés előtt | szinonima, mindig érvényes szűrő, más rendezés (`$event->query->withTerm()`, `withFilter()`, `withTypes()`, `withSort()`) |
| `SearchResultEvent` | keresés után | találat átrendezése, kiemelése |
| `DocumentEvent` | oldal vagy entitás indexelése előtt | súlyozás, plusz szöveg vagy facet; `null`: ne kerüljön be |
| `SuggestEvent` | javaslatok | saját javaslat, törlés, sorrend |
| `SearchLogEvent` | naplózás előtt | kifejezés átírása; `null`: ne kerüljön be |

```php
#[AsEventListener]
public function onDocument(DocumentEvent $event): void
{
    if ($event->subject instanceof NewsPage && null !== $event->document) {
        // a readonly dokumentum helyett új készül
        $d = $event->document;
        $event->document = new SearchDocument($d->id, $d->type, $d->lang, $d->title, $d->summary, $d->content, $d->url, $d->date, 2.0, $d->facets);
    }
}
```

A `SearchEvent` a látogató kérését nem írja át: a linkekben és a mezőben az marad, amit beírt. Ha az indexelt tartalmat befolyásoló listener változik, `hgabka:search:reindex` kell.

Ha egy egész lépés más:

- **Szolgáltatás cseréje vagy dekorálása:** `SearchServiceInterface`, `SuggesterInterface`, `SearchLoggerInterface`, `SearchEngineInterface`.
- **Tartalom:** `SearchContentProviderInterface`, `IndexableInterface`, `FacetValueResolverInterface`, `FacetLabelResolverInterface`, `EntitySourceInterface`, `SearchSourceInterface`.
- **Keresőoldal:** a `SearchPageController` örökölhető (`extendContext()`, `log()`, `suggestions()`); a saját osztály `readonly`, szolgáltatás `controller.service_arguments` taggel, és a keresőoldal `getControllerAction()` metódusa adja vissza.
- **Sablonok:** a `templates/bundles/HgabkaSearchBundle/search/` alatt `{% extends '@!HgabkaSearch/search/_results.html.twig' %}`, és csak a kívánt blokk: `hit`, `hit_title`, `hit_text`, `nothing`, `pager`; az űrlapnál `fields`, a facetnél `group`, az oldalnál `content`.
- **JavaScript:** az űrlap `hg-search:suggestions` (a `detail.items` módosítható) és `hg-search:choose` eseményt küld, mindkettő `preventDefault()`-tal leállítható.

## Konfiguráció

```yaml
hgabka_search:
    engine: database # a motor neve
    database:
        connection: default # a Doctrine kapcsolat
```

A projekt saját motorja a `Hgabka\SearchBundle\Engine\SearchEngineInterface`-t valósítja meg; autoconfigure
mellett azon a néven regisztrálódik, amelyet a `getName()` visszaad.

## Tesztek

Az adatbázis motor tesztjeihez olyan adatbázis kell, amelynek a keresőtábláit eldobhatják:

```bash
SEARCH_TEST_DATABASE_URL=pdo-mysql://db:db@db:3306/db vendor/bin/phpunit
```

A Solr motoréihoz a `solr/configset`-ből készült core kell, a dokumentumait törlik:

```bash
SEARCH_TEST_SOLR_URL=http://solr:8983 vendor/bin/phpunit   # a "test" core
```

Az Elasticsearch és az OpenSearch tesztjei törlik a `hg_search_test*` indexeket:

```bash
SEARCH_TEST_ELASTICSEARCH_URL=http://elasticsearch:9200 vendor/bin/phpunit
SEARCH_TEST_OPENSEARCH_URL=http://opensearch:9200 vendor/bin/phpunit
```

A Meilisearch tesztjei a `hg_search_test*` indexeket törlik:

```bash
SEARCH_TEST_MEILISEARCH_URL=http://meilisearch:7700 SEARCH_TEST_MEILISEARCH_KEY=ddev-search-master-key vendor/bin/phpunit
```

## Headless JSON API

Opt-in: az útvonalakat a kívánt prefixszel kell importálni.

```yaml
hgabka_search_api:
    resource: '@HgabkaSearchBundle/config/routing_api.yaml'
    prefix: /api/v1
```

| Végpont | Válasz |
| --- | --- |
| `GET /search/{locale}?q=&page=&limit=` | `{term, locale, page, pages, total, suggestion, hits, facets}`; `limit` 1–50; szűrők facettánként tömbként (`tag[]=php`) |
| `GET /search/{locale}/suggest?q=` | `{term, suggestions: [{title, url}]}` |

A kiemelések (`titleHighlight`, `textHighlight`) `<mark>` elemeket tartalmazó HTML-ek. Ha a kereső nem elérhető, 503. A keresés naplózása a keresőoldaléval azonos, de a gyorsítótárból (60 mp) kiszolgált kérések nem kerülnek a naplóba.

Ha a node-bundle (8.24) is telepítve van, a végpontok bekerülnek a `GET /openapi.json` leírásba, a hibák JSON-ok és a válaszok sütimentesek.
