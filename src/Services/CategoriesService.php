<?php

namespace NextDeveloper\Commons\Services;

use NextDeveloper\Commons\Authorization\Roles\CommonsAdminRole;
use NextDeveloper\Commons\Database\Models\Categories;
use NextDeveloper\Commons\Database\Models\Meta;
use NextDeveloper\Commons\Exceptions\NotAllowedException;
use NextDeveloper\Commons\Services\AbstractServices\AbstractCategoriesService;
use NextDeveloper\IAM\Database\Scopes\AuthorizationScope;
use NextDeveloper\IAM\Helpers\UserHelper;

/**
 * This class is responsible from managing the data for Categories
 *
 * Class CategoriesService.
 *
 * @package NextDeveloper\Commons\Database\Models
 */
class CategoriesService extends AbstractCategoriesService
{

    // EDIT AFTER HERE - WARNING: ABOVE THIS LINE MAY BE REGENERATED AND YOU MAY LOSE CODE

    /**
     * A category belongs to a domain. A caller that does not name one gets the domain of the account
     * it works in, which it has no other way to look up.
     *
     * Categories are tenant owned: the owner account and user always come from the session (never from the
     * request) and a category is private unless the caller explicitly marks it public.
     */
    public static function create(array $data)
    {
        if (!array_key_exists('common_domain_id', $data) || $data['common_domain_id'] === null) {
            $data['common_domain_id'] = UserHelper::currentAccount()?->common_domain_id;
        }

        // Ownership comes from the session; anything the client sent for these is overwritten.
        $data['iam_account_id'] = UserHelper::currentAccount()->id;
        $data['iam_user_id'] = UserHelper::me()->id;

        // Private by default; only an explicit true makes it visible to every account.
        $data['is_public'] = (bool) ($data['is_public'] ?? false);

        $data = self::resolveParent($data);

        return parent::create($data);
    }

    /**
     * Owner columns can never be changed through an update. The visibility scope on CommonsUserRole already
     * hides other accounts' categories (and system categories) from the lookup, so a foreign category ends
     * up as "cannot find the related object" in the abstract service.
     */
    public static function update($id, array $data)
    {
        // Ownership is immutable; ignore whatever the client sent.
        unset($data['iam_account_id'], $data['iam_user_id']);

        if (array_key_exists('is_public', $data)) {
            $data['is_public'] = (bool) $data['is_public'];
        }

        $data = self::resolveParent($data, $id);

        return parent::update($id, $data);
    }

    /**
     * A category in use (child categories, marketplace products) cannot be deleted; otherwise the
     * owner would silently orphan data.
     */
    public static function delete($id)
    {
        $model = Categories::where('uuid', $id)->first();

        if ($model) {
            if (Categories::where('common_category_id', $model->id)->exists()) {
                throw new NotAllowedException('This category has sub categories. Please remove them first.');
            }

            $productsClass = '\NextDeveloper\Marketplace\Database\Models\Products';

            if (class_exists($productsClass)
                && $productsClass::withoutGlobalScopes()->where('common_category_id', $model->id)->exists()) {
                throw new NotAllowedException('This category is used by products. Please move the products first.');
            }
        }

        return parent::delete($id);
    }

    /**
     * The parent must be shared or the account's own. It is looked up without AuthorizationScope because on a
     * POST/PATCH that scope covers own rows only, so a shared parent was refused. The id replaces the uuid:
     * the abstract service passes an integer through unchanged.
     */
    private static function resolveParent(array $data, ?string $selfUuid = null): array
    {
        $parentUuid = $data['common_category_id'] ?? null;

        if (!$parentUuid) {
            return $data;
        }

        if ($selfUuid && $parentUuid === $selfUuid) {
            throw new NotAllowedException('A category cannot be its own parent.');
        }

        $accountId = UserHelper::currentAccount()->id;

        $parent = Categories::withoutGlobalScope(AuthorizationScope::class)
            ->where('uuid', $parentUuid)
            ->where(function ($query) use ($accountId) {
                $query->whereNull('iam_account_id')
                    ->orWhere('iam_account_id', $accountId);
            })
            ->first();

        if (!$parent) {
            throw new NotAllowedException('The parent category cannot be found or you are not allowed to use it.');
        }

        $data['common_category_id'] = $parent->id;

        return $data;
    }

    /**
     * Hides a shared category for the current account only, or shows it again.
     *
     * The choice is one common_meta row per account and category. (object_id, object_type, key) is unique there,
     * so the key carries the account.
     */
    public static function setHidden(string $uuid, bool $isHidden): Categories
    {
        self::assertCanHide();

        $category = Categories::withoutGlobalScope(AuthorizationScope::class)
            ->where('uuid', $uuid)
            ->whereNull('iam_account_id')
            ->first();

        if (!$category) {
            throw new NotAllowedException('Only shared categories can be hidden.');
        }

        $attributes = [
            'object_type' => Categories::class,
            'object_id' => $category->id,
            'key' => self::hiddenKey(UserHelper::currentAccount()->id),
        ];

        if ($isHidden) {
            Meta::withoutGlobalScope(AuthorizationScope::class)->firstOrCreate($attributes, [
                'value' => true,
                'iam_account_id' => UserHelper::currentAccount()->id,
                'iam_user_id' => UserHelper::me()->id,
            ]);
        } else {
            Meta::withoutGlobalScope(AuthorizationScope::class)->where($attributes)->delete();
        }

        request()->attributes->remove(self::hiddenKey(UserHelper::currentAccount()->id));

        return $category;
    }

    /**
     * Ids of the shared categories the current account has hidden. Read once per request.
     *
     * @return array<int, int>
     */
    public static function hiddenCategoryIds(): array
    {
        $account = UserHelper::me() ? UserHelper::currentAccount() : null;

        if (!$account) {
            return [];
        }

        $key = self::hiddenKey($account->id);

        if (!request()->attributes->has($key)) {
            $ids = Meta::withoutGlobalScopes()
                ->where('object_type', Categories::class)
                ->where('key', $key)
                ->pluck('object_id')
                ->all();

            request()->attributes->set($key, $ids);
        }

        return request()->attributes->get($key);
    }

    /**
     * What the current account may do with a category. It differs per account, so it is never cached with the
     * transformed category. Empty when nobody is logged in (public pages).
     *
     * @return array{}|array{is_mine: bool, is_shared: bool, is_hidden: bool, can_update: bool, can_delete: bool}
     */
    public static function accessFlags(Categories $category): array
    {
        $account = UserHelper::me() ? UserHelper::currentAccount() : null;

        if (!$account) {
            return [];
        }

        $isShared = $category->iam_account_id === null;
        $isMine = !$isShared && (int) $category->iam_account_id === (int) $account->id;
        $isReachable = $isMine || self::writesEveryCategory();

        return [
            'is_mine' => $isMine,
            'is_shared' => $isShared,
            'is_hidden' => in_array($category->id, self::hiddenCategoryIds()),
            'can_update' => $isReachable && self::isAllowed('update', $category),
            'can_delete' => $isReachable && self::isAllowed('delete', $category),
        ];
    }

    /**
     * The policy looks only at these columns, so rows that share them share one check per request.
     */
    private static function isAllowed(string $operation, Categories $category): bool
    {
        $key = implode('_', [
            'category_policy', $operation, UserHelper::me()->id,
            $category->iam_account_id, $category->iam_user_id, (int) $category->is_public,
        ]);

        if (!request()->attributes->has($key)) {
            request()->attributes->set($key, (bool) UserHelper::can($operation, $category));
        }

        return request()->attributes->get($key);
    }

    private static function hiddenKey(int $accountId): string
    {
        return 'hidden_for_account_' . $accountId;
    }

    /**
     * The hide routes have more than two URI segments, which the Authorize middleware does not check.
     */
    private static function assertCanHide(): void
    {
        $role = UserHelper::me() ? UserHelper::getRoleForModel(new Categories()) : null;
        $operations = $role ? app($role->class)->allowedOperations() : [];

        if (!array_intersect(['common_categories:update', '*:*'], $operations)) {
            throw new NotAllowedException('You are not allowed to hide categories.');
        }
    }

    /**
     * Platform roles are not limited to the categories of one account.
     */
    private static function writesEveryCategory(): bool
    {
        $key = 'writes_every_category_' . UserHelper::me()->id;

        if (!request()->attributes->has($key)) {
            $role = UserHelper::getRoleForModel(new Categories());

            request()->attributes->set(
                $key,
                $role && in_array($role->name, [CommonsAdminRole::NAME, 'system-admin'], true)
            );
        }

        return request()->attributes->get($key);
    }

    public static function getPublicCategories($domainUuid) {
        $domain = \NextDeveloper\Commons\Database\Models\Domains::withoutGlobalScope(AuthorizationScope::class)
            ->where('uuid', $domainUuid)
            ->first();

        $categories = Categories::withoutGlobalScope(AuthorizationScope::class)
            ->where('common_domain_id', $domain->id)
            // Private (tenant) categories must never leak through the public listing.
            ->where('is_public', true)
            ->get();

        return $categories;
    }
}
