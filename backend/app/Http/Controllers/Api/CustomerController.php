<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CustomerRequest;
use App\Models\Customer;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    public function index(Request $request)
    {
        $query = Customer::query()->withCount('quotes')->orderBy('name');
        if ($q = $request->query('q')) {
            $query->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%"));
        }

        return $query->paginate($this->perPage($request));
    }

    public function store(CustomerRequest $request)
    {
        return response()->json(Customer::create($request->validated()), 201);
    }

    public function show(Customer $customer)
    {
        $customer->load(['quotes' => fn ($q) => $q->orderByDesc('id')->select('id', 'customer_id', 'number', 'version', 'title', 'status', 'total', 'created_at', 'valid_until')]);

        return $customer;
    }

    public function update(CustomerRequest $request, Customer $customer)
    {
        $customer->update($request->validated());

        return $customer;
    }

    public function destroy(Customer $customer)
    {
        if ($customer->quotes()->exists()) {
            return response()->json(['message' => 'El cliente tiene presupuestos asociados y no se puede eliminar.'], 422);
        }
        $customer->delete();

        return response()->noContent();
    }
}
