<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class ProductController extends Controller
{
    /** List products and services. */
    public function index(): AnonymousResourceCollection
    {
        return ProductResource::collection(Product::query()->orderBy('name')->paginate(50));
    }

    /** Create a product or service. */
    public function store(ProductRequest $request): ProductResource
    {
        return new ProductResource(Product::query()->create($request->payload()));
    }

    /** Show a product. */
    public function show(Product $product): ProductResource
    {
        Gate::authorize('view', $product);

        return new ProductResource($product);
    }

    /** Update a product. Existing invoice lines keep the price they were created with. */
    public function update(ProductRequest $request, Product $product): ProductResource
    {
        $product->update($request->payload());

        return new ProductResource($product);
    }

    /** Delete a product (owner only). */
    public function destroy(Product $product): Response
    {
        Gate::authorize('delete', $product);
        $product->delete();

        return response()->noContent();
    }
}
