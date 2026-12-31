<?php

namespace NextDeveloper\Commons\Http\Controllers\Domains;

use Illuminate\Http\Request;
use NextDeveloper\Commons\Database\Filters\DomainsQueryFilter;
use NextDeveloper\Commons\Database\Models\Domains;
use NextDeveloper\Commons\Http\Controllers\AbstractController;
use NextDeveloper\Commons\Http\Requests\Domains\DomainsCreateRequest;
use NextDeveloper\Commons\Http\Requests\Domains\DomainsUpdateRequest;
use NextDeveloper\Commons\Http\Response\ResponsableFactory;
use NextDeveloper\Commons\Http\Traits\Addresses;
use NextDeveloper\Commons\Http\Traits\Tags;
use NextDeveloper\Commons\Exceptions\DomainOwnershipException;
use NextDeveloper\Commons\Services\DomainClaimService;
use NextDeveloper\Commons\Services\DomainsService;
use NextDeveloper\IAM\Helpers\UserHelper;

class DomainsController extends AbstractController
{
    private $model = Domains::class;

    use Tags;
    use Addresses;
    /**
     * This method returns the list of domains.
     *
     * optional http params:
     * - paginate: If you set paginate parameter, the result will be returned paginated.
     *
     * @param  DomainsQueryFilter $filter  An object that builds search query
     * @param  Request            $request Laravel request object, this holds all data about request. Automatically populated.
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(DomainsQueryFilter $filter, Request $request)
    {
        $data = DomainsService::get($filter, $request->all());

        return ResponsableFactory::makeResponse($this, $data);
    }

    /**
     * This function returns the list of actions that can be performed on this object.
     *
     * @return void
     */
    public function getActions()
    {
        $data = DomainsService::getActions();

        return ResponsableFactory::makeResponse($this, $data);
    }

    /**
     * Makes the related action to the object
     *
     * @param  $objectId
     * @param  $action
     * @return array
     */
    public function doAction($objectId, $action)
    {
        $actionId = DomainsService::doAction($objectId, $action, request()->all());

        return $this->withArray(
            [
            'action_id' =>  $actionId
            ]
        );
    }

    /**
     * This method receives ID for the related model and returns the item to the client.
     *
     * @param  $domainsId
     * @return mixed|null
     * @throws \Laravel\Octane\Exceptions\DdException
     */
    public function show($ref)
    {
        //  Here we are not using Laravel Route Model Binding. Please check routeBinding.md file
        //  in NextDeveloper Platform Project
        $model = DomainsService::getByRef($ref);

        return ResponsableFactory::makeResponse($this, $model);
    }

    /**
     * This method returns the list of sub objects the related object. Sub object means an object which is preowned by
     * this object.
     *
     * It can be tags, addresses, states etc.
     *
     * @param  $ref
     * @param  $subObject
     * @return void
     */
    public function relatedObjects($ref, $subObject)
    {
        $objects = DomainsService::relatedObjects($ref, $subObject);

        return ResponsableFactory::makeResponse($this, $objects);
    }

    /**
     * This method created Domains object on database.
     *
     * @param  DomainsCreateRequest $request
     * @return mixed|null
     * @throws \NextDeveloper\Commons\Exceptions\CannotCreateModelException
     */
    public function store(DomainsCreateRequest $request)
    {
        if($request->has('validateOnly') && $request->get('validateOnly') == true) {
            return [
                'validation'    =>  'success'
            ];
        }

        // An account adding its own domain: a known name is selected or claimed instead of refused (leo4#1661)
        $model = DomainsService::createOrClaim($request->validated());

        return ResponsableFactory::makeResponse($this, $model);
    }

    /**
     * This method updates Domains object on database.
     *
     * @param  $domainsId
     * @param  DomainsUpdateRequest $request
     * @return mixed|null
     * @throws \NextDeveloper\Commons\Exceptions\CannotCreateModelException
     */
    public function update($domainsId, DomainsUpdateRequest $request)
    {
        if($request->has('validateOnly') && $request->get('validateOnly') == true) {
            return [
                'validation'    =>  'success'
            ];
        }

        $model = DomainsService::update($domainsId, $request->validated());

        return ResponsableFactory::makeResponse($this, $model);
    }

    /**
     * This method updates Domains object on database.
     *
     * @param  $domainsId
     * @return mixed|null
     * @throws \NextDeveloper\Commons\Exceptions\CannotCreateModelException
     */
    public function destroy($domainsId)
    {
        $model = DomainsService::delete($domainsId);

        return $this->noContent();
    }

    // EDIT AFTER HERE - WARNING: ABOVE THIS LINE MAY BE REGENERATED AND YOU MAY LOSE CODE

    /**
     * The DNS TXT record the current account has to publish to prove it owns the domain.
     *
     * body: name
     */
    public function verificationRecord(Request $request)
    {
        [$domain, $account] = $this->domainForVerification($request);

        return ResponsableFactory::makeResponse($this, DomainClaimService::record($domain, $account));
    }

    /**
     * Checks the DNS TXT record and makes the domain a verified domain of the current account.
     *
     * body: name
     */
    public function verify(Request $request)
    {
        [$domain, $account] = $this->domainForVerification($request);

        $domain = DomainClaimService::verify($domain, $account);

        return ResponsableFactory::makeResponse($this, $domain);
    }

    private function domainForVerification(Request $request): array
    {
        $request->validate(['name' => 'required|string|max:253']);

        $account = UserHelper::currentAccount();

        if (! $account) {
            throw new DomainOwnershipException('Select an account first.', 403);
        }

        $domain = DomainClaimService::findByName($request->input('name'));

        if (! $domain) {
            throw new DomainOwnershipException('Add the domain to your account first.', 404);
        }

        return [$domain, $account];
    }

}
