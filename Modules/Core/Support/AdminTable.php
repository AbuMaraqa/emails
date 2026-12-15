<?php

namespace Modules\Core\Support;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * The data behind every admin table: filters, sort and page from the URL, one paginated shape for
 * the DataTable component. Rows are mapped to explicit arrays, so a model never leaks a column.
 */
class AdminTable
{
    public const PAGE_SIZES = [10, 25, 50, 100];

    /** @var array<int, AllowedFilter|string> */
    private array $filters = [];

    /** @var array<int, AllowedSort|string> */
    private array $sorts = [];

    private string $defaultSort = '-id';

    private ?string $tieBreaker = null;

    private ?Closure $prepare = null;

    private function __construct(private readonly Builder $query) {}

    public static function for(Builder $query): self
    {
        return new self($query);
    }

    public function filters(AllowedFilter|string ...$filters): self
    {
        $this->filters = [...$this->filters, ...$filters];

        return $this;
    }

    public function sorts(AllowedSort|string ...$sorts): self
    {
        $this->sorts = $sorts;

        return $this;
    }

    /**
     * The order when the URL asks for none: one sort, or several separated by commas
     * ("units,-stock"). The first is the one the table shows as sorted.
     */
    public function defaultSort(string $sort): self
    {
        $this->defaultSort = $sort;

        return $this;
    }

    /**
     * A unique column ordered by after the chosen sort, so rows that tie on it keep one order and
     * no row shows on two pages (or none).
     */
    public function tieBreaker(string $column): self
    {
        $this->tieBreaker = $column;

        return $this;
    }

    /**
     * What the rows of a page need and no relation gives, read once for all of them: called with the
     * page's models before rows() turns each into a row.
     *
     * @param  Closure(Collection): void  $prepare
     */
    public function prepare(Closure $prepare): self
    {
        $this->prepare = $prepare;

        return $this;
    }

    /**
     * A free text search on the given translated column (and plain columns), case-insensitive.
     *
     * @param  list<string>  $columns
     */
    public function search(array $columns = [], ?string $translated = 'name'): self
    {
        $this->filters[] = AllowedFilter::callback('search', function (Builder $query, mixed $value) use ($columns, $translated): void {
            $term = AdminFilter::likeTerm($value);

            $query->where(function (Builder $query) use ($columns, $translated, $term): void {
                foreach ($columns as $column) {
                    $query->orWhereLike($column, $term);
                }

                if ($translated !== null) {
                    $query->orWhereHas('translations', fn (Builder $query) => $query->whereLike($translated, $term));
                }
            });
        });

        return $this;
    }

    /**
     * @param  Closure(mixed): array<string, mixed>  $row
     * @return array{data: list<array<string, mixed>>, meta: array<string, int|null>, query: array<string, mixed>}
     */
    public function rows(Closure $row, ?Request $request = null): array
    {
        $request ??= request();

        $perPage = (int) $request->integer('perPage', self::PAGE_SIZES[1]);
        $perPage = in_array($perPage, self::PAGE_SIZES, true) ? $perPage : self::PAGE_SIZES[1];

        $paginator = QueryBuilder::for($this->query, $request)
            ->allowedFilters(...$this->filters)
            ->allowedSorts(...$this->sorts)
            ->defaultSort(...explode(',', $this->defaultSort))
            ->when($this->tieBreaker !== null, fn ($query) => $query->orderBy($this->tieBreaker))
            ->paginate($perPage)
            ->withQueryString();

        if ($this->prepare !== null) {
            ($this->prepare)($paginator->getCollection());
        }

        return [
            'data' => $paginator->getCollection()->map($row)->values()->all(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
            'query' => [
                'filter' => (object) array_filter((array) $request->input('filter', []), fn ($value) => $value !== null && $value !== ''),
                'sort' => $request->input('sort', explode(',', $this->defaultSort)[0]),
            ],
        ];
    }
}
