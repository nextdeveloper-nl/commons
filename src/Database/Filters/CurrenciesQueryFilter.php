<?php

namespace NextDeveloper\Commons\Database\Filters;

use Illuminate\Database\Eloquent\Builder;
use NextDeveloper\Commons\Database\Filters\AbstractQueryFilter;
    

/**
 * This class automatically puts where clause on database so that use can filter
 * data returned from the query.
 */
class CurrenciesQueryFilter extends AbstractQueryFilter
{

    /**
     * @var Builder
     */
    protected $builder;

    public function code($value)
    {
        return $this->builder->where('code', 'ilike', '%' . $value . '%');
    }


    public function name($value)
    {
        return $this->builder->where('name', 'ilike', '%' . $value . '%');
    }


    public function commonCountryId($value)
    {
            $commonCountry = \NextDeveloper\Commons\Database\Models\Countries::where('uuid', $value)->first();

        if($commonCountry) {
            return $this->builder->where('common_country_id', '=', $commonCountry->id);
        }
    }

        //  This is an alias function of commonCountry
    public function common_country_id($value)
    {
        return $this->commonCountry($value);
    }

    // EDIT AFTER HERE - WARNING: ABOVE THIS LINE MAY BE REGENERATED AND YOU MAY LOSE CODE

    /**
     * One search text for the currency pickers: matches the code OR the name, case-insensitive.
     * An exact code match comes first (TRY), then codes that start with the text, then the rest by name.
     */
    public function search($value)
    {
        $value = trim((string) $value);

        if ($value === '') {
            return $this->builder;
        }

        $table = $this->builder->getModel()->getTable();
        $like = '%' . addcslashes($value, '%_\\') . '%';

        $this->builder->where(function ($query) use ($table, $like) {
            $query->where($table . '.code', 'ilike', $like)
                ->orWhere($table . '.name', 'ilike', $like);
        });

        return $this->builder
            ->orderByRaw(
                'CASE WHEN upper(' . $table . '.code) = ? THEN 0 WHEN upper(' . $table . '.code) LIKE ? THEN 1 ELSE 2 END',
                [mb_strtoupper($value), addcslashes(mb_strtoupper($value), '%_\\') . '%']
            )
            ->orderBy($table . '.name');
    }

    /**
     * The table holds one row per country, so a code appears many times (EUR, USD, AUD ...).
     * unique_code=true keeps one row per code: the lowest id, so the same row is chosen every time.
     * Rows are not merged or deleted: records that point at another row of the same code still resolve by uuid.
     */
    public function uniqueCode($value)
    {
        if (!filter_var($value, FILTER_VALIDATE_BOOLEAN)) {
            return $this->builder;
        }

        $table = $this->builder->getModel()->getTable();

        return $this->builder->whereIn($table . '.id', function ($query) use ($table) {
            $query->selectRaw('min(id)')->from($table)->groupBy('code');
        });
    }

    //  This is an alias function of uniqueCode
    public function unique_code($value)
    {
        return $this->uniqueCode($value);
    }










}
