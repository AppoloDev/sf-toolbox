# GroupAndOrderCriteria

- Trait : `AppoloDev\SFToolboxBundle\Domain\Repository\Criteria\GroupAndOrderCriteria`
- Fichier source : `src/Domain/Repository/Criteria/GroupAndOrderCriteria.php`

## Rôle

Trait apportant tri, regroupement et indexation des résultats, à combiner avec [`BuilderCriteria`](BuilderCriteria.md).

## API

### `random(): self`

Tri aléatoire (`ORDER BY rand()`). Attention, coûteux sur de grosses tables (à réserver aux petits volumes de données, ex: mise en avant aléatoire de quelques éléments).

```php
$repository->getQB()->random()->limit(5)->getResults();
```

### `order(string $field, \SortDirection|string $direction = \SortDirection::Ascending, ?string $customAlias = null): self`

Ajoute un tri (`ORDER BY champ direction`). Chainable plusieurs fois pour un tri multi-critères (utilise `addOrderBy`, donc n'écrase pas les tris précédents).

`$direction` accepte l'enum `\SortDirection` (natif en PHP 8.6, polyfill `symfony/polyfill-php86` avant) ou, par compatibilité, une chaîne `'ASC'`/`'DESC'` (insensible à la casse), convertie en enum avant d'être passée à Doctrine. Doctrine ORM 3.7 déprécie le passage d'une chaîne à `orderBy()`/`addOrderBy()` : passer par `order()` évite donc ce warning dans les deux cas. Toute autre chaîne lève une `\InvalidArgumentException`.

```php
$repository->getQB()->order('category')->order('createdAt', \SortDirection::Descending)->getResults();
// équivalent, toujours supporté : ->order('createdAt', 'DESC')
```

### `groupBy(string $field, ?string $customAlias = null): self`

Ajoute un regroupement (`GROUP BY champ`). Chainable plusieurs fois (utilise `addGroupBy`).

```php
$repository->getQB()->select('category')->countItem('id', addSelect: true)->groupBy('category')->getArrayResults();
```

### `indexBy(string $field, ?string $customAlias = null): self`

Configure l'indexation Doctrine des résultats hydratés par la valeur d'un champ (`$qb->indexBy()`), directement au niveau de la requête (contrairement à [`BuilderCriteria::getResultsIndexedBy()`](BuilderCriteria.md), qui ré-indexe *après* hydratation, en PHP).

```php
$repository->getQB()->indexBy('slug')->getResults(); // tableau indexé par 'slug' dès l'hydratation
```

## Exemple d'usage complet

```php
$latestBooks = $bookRepository
    ->getQB()
    ->eq('enabled', true)
    ->order('publishedAt', 'DESC')
    ->limit(20)
    ->getResults();
```

## Voir aussi

- [BuilderCriteria](BuilderCriteria.md) — `getResultsIndexedBy()`/`getResultsIndexedById()`, alternative à `indexBy()` qui réindexe en PHP après hydratation.
