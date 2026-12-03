<?php

namespace NextDeveloper\Commons\Http\Requests\Categories;

use JetBrains\PhpStorm\ArrayShape;
use NextDeveloper\Commons\Http\Requests\AbstractFormRequest;

class CategoriesCreateRequest extends AbstractFormRequest
{

    /**
     * @return array
     */
    public function rules()
    {
        return [
            'slug' => 'required|string',
        'name' => 'required|string',
        'description' => 'nullable|string',
        'url' => 'nullable|string',
        'is_active' => 'boolean',
        'common_domain_id' => 'nullable|exists:common_domains,uuid|uuid',
        'common_category_id' => 'nullable|exists:common_categories,uuid|uuid',
        'position' => 'integer',
        'object_type' => 'nullable|string',
        'object_id' => 'nullable',
        // Visibility flag. Owner columns (iam_account_id / iam_user_id) are never accepted from the client.
        'is_public' => 'boolean',
        ];
    }
    // EDIT AFTER HERE - WARNING: ABOVE THIS LINE MAY BE REGENERATED AND YOU MAY LOSE CODE\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n\n

    /**
     * Position is optional: an empty value is sent as null and the column accepts it.
     */
    protected function validationRules()
    {
        return array_merge(parent::validationRules(), [
            'position' => 'nullable|integer',
        ]);
    }
}
