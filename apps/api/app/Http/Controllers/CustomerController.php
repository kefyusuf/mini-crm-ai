<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCustomerRequest;
use App\Http\Requests\UpdateCustomerRequest;
use App\Http\Resources\CustomerResource;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

final class CustomerController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:160'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $query = Customer::query();

        if (isset($filters['search']) && trim($filters['search']) !== '') {
            $pattern = '%'.mb_strtolower(trim($filters['search'])).'%';

            $query->where(function (Builder $builder) use ($pattern): void {
                $builder->whereRaw('LOWER(name) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$pattern]);
            });
        }

        return CustomerResource::collection(
            $query->orderByDesc('id')
                ->paginate($filters['per_page'] ?? 15)
                ->withQueryString()
        );
    }

    public function store(StoreCustomerRequest $request): JsonResponse
    {
        try {
            $customer = Customer::create($request->validated());
        } catch (UniqueConstraintViolationException $exception) {
            $this->throwCustomerEmailConflict($exception);
        }

        return (new CustomerResource($customer))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Customer $customer): CustomerResource
    {
        return new CustomerResource($customer);
    }

    public function update(
        UpdateCustomerRequest $request,
        Customer $customer
    ): CustomerResource {
        try {
            $customer->update($request->validated());
        } catch (UniqueConstraintViolationException $exception) {
            $this->throwCustomerEmailConflict($exception);
        }

        return new CustomerResource($customer->refresh());
    }

    private function throwCustomerEmailConflict(UniqueConstraintViolationException $exception): never
    {
        $error = $exception->errorInfo;
        // PostgreSQL's first line names the constraint. Following detail lines
        // can contain request values and do not identify which index failed.
        $constraintMessage = explode("\n", $error[2] ?? '', 2)[0];
        if (($error[0] ?? null) === '23505' && str_contains($constraintMessage, '"customers_email_unique"')) {
            throw ValidationException::withMessages(['email' => [__('validation.unique', ['attribute' => 'email'])]]);
        }

        throw $exception;
    }
}
