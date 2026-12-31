<?php

namespace NextDeveloper\Commons\Database\Filters;

use Illuminate\Database\Eloquent\Builder;

/**
 * Filters of GET /commons/command-logs. Every filter is an exact match except the date range.
 * Example: ?module=monitoring&operation=delete&created_at_start=2026-11-01
 *
 * To leave noise out: exclude_module, exclude_resource, exclude_operation and exclude_action take one value, a
 * comma separated list or an array, e.g. ?exclude_operation=read&exclude_module=leo,commons
 * ?via=mcp keeps only what was done through MCP (AI tools and the panel assistant).
 */
class CommandLogsQueryFilter extends AbstractQueryFilter
{
    /**
     * @var Builder
     */
    protected $builder;

    public function module($value)
    {
        return $this->builder->where('module', $value);
    }

    public function resource($value)
    {
        return $this->builder->where('resource', $value);
    }

    public function operation($value)
    {
        return $this->builder->where('operation', $value);
    }

    public function action($value)
    {
        return $this->builder->where('action', $value);
    }

    public function objectType($value)
    {
        return $this->builder->where('object_type', $value);
    }

    public function objectId($value)
    {
        return $this->builder->where('object_id', $value);
    }

    public function source($value)
    {
        return $this->builder->where('source', $value);
    }

    public function status($value)
    {
        return $this->builder->where('status', $value);
    }

    /** The user, by uuid (public ids are never integer ids). */
    public function iamUserId($value)
    {
        $user = \NextDeveloper\IAM\Database\Models\Users::where('uuid', $value)->first();

        return $this->builder->where('iam_user_id', $user ? $user->id : null);
    }

    //  Snake case aliases: the filter name is the query key as sent, and the panel sends camelCase while the API
    //  documentation (and other clients) use snake_case, so both forms are accepted.
    public function object_type($value)
    {
        return $this->objectType($value);
    }

    public function object_id($value)
    {
        return $this->objectId($value);
    }

    public function iam_user_id($value)
    {
        return $this->iamUserId($value);
    }

    public function createdAtStart($date)
    {
        return $this->builder->where('created_at', '>=', $date);
    }

    public function createdAtEnd($date)
    {
        return $this->builder->where('created_at', '<=', $date);
    }

    //  Snake case aliases, same as the other filters
    public function created_at_start($value)
    {
        return $this->createdAtStart($value);
    }

    public function created_at_end($value)
    {
        return $this->createdAtEnd($value);
    }

    public function exclude_module($value)
    {
        return $this->without('module', $value);
    }

    public function exclude_resource($value)
    {
        return $this->without('resource', $value);
    }

    public function exclude_operation($value)
    {
        return $this->without('operation', $value);
    }

    public function exclude_action($value)
    {
        return $this->without('action', $value);
    }

    //  Camel case aliases, as the panel sends them
    public function excludeModule($value)
    {
        return $this->exclude_module($value);
    }

    public function excludeResource($value)
    {
        return $this->exclude_resource($value);
    }

    public function excludeOperation($value)
    {
        return $this->exclude_operation($value);
    }

    public function excludeAction($value)
    {
        return $this->exclude_action($value);
    }

    /** How the command arrived, from context.via (currently only "mcp"). */
    public function via($value)
    {
        return $this->builder->where('context->via', $value);
    }

    /** Leaves out the listed values; rows with no value in the column stay. */
    private function without(string $column, $value)
    {
        $values = is_array($value) ? $value : explode(',', (string) $value);
        $values = array_values(array_filter(array_map('trim', array_filter($values, 'is_string')), 'strlen'));

        if ($values === []) {
            return $this->builder;
        }

        return $this->builder->where(
            fn ($query) => $query->whereNull($column)->orWhereNotIn($column, $values)
        );
    }
}
