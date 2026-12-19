<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Domain\Exceptions\InvoiceRuleViolation;
use App\Http\Controllers\Controller;
use App\Http\Requests\CustomerRequest;
use App\Http\Resources\CustomerResource;
use App\Models\Customer;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class CustomerController extends Controller
{
    /** List customers. */
    public function index(): AnonymousResourceCollection
    {
        return CustomerResource::collection(Customer::query()->orderBy('name')->paginate(50));
    }

    /** Create a customer. */
    public function store(CustomerRequest $request): CustomerResource
    {
        return new CustomerResource(Customer::query()->create($request->payload()));
    }

    /** Show a customer. */
    public function show(Customer $customer): CustomerResource
    {
        Gate::authorize('view', $customer);

        return new CustomerResource($customer);
    }

    /** Update a customer. */
    public function update(CustomerRequest $request, Customer $customer): CustomerResource
    {
        $customer->update($request->payload());

        return new CustomerResource($customer);
    }

    /** Delete a customer (owner only, and only if they have no invoices). */
    public function destroy(Customer $customer): Response
    {
        Gate::authorize('delete', $customer);

        if ($customer->invoices()->exists()) {
            throw new InvoiceRuleViolation('This customer has invoices and cannot be deleted.');
        }
        $customer->delete();

        return response()->noContent();
    }
}
