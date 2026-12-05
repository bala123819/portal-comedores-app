<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Merma;
use App\Models\NutritionalGroup;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Grupos nutricionales, resumen nutricional de una merma y base unificada de productos. */
class NutritionController extends Controller
{
    /** GET /nutritional-groups */
    public function groups(): JsonResponse
    {
        return $this->ok(NutritionalGroup::orderBy('display_order')->get()
            ->map(fn ($g) => $g->only(['id', 'name', 'code', 'daily_recommended_grams', 'color', 'display_order'])));
    }

    /** GET /nutrition/merma/{id}/summary — kg por grupo nutricional. */
    public function mermaSummary(Request $request, string $merma): JsonResponse
    {
        $m = Merma::with('products.nutritionalGroup')->where('tenant_id', $request->user()->tenant_id)->find($merma);
        if (! $m) {
            return $this->fail(404, 'Merma no encontrada');
        }
        $byGroup = $m->products->groupBy(fn ($p) => $p->nutritionalGroup?->code ?? 'otros')
            ->map(fn ($ps, $code) => ['code' => $code, 'total_kg' => round($ps->sum(fn ($p) => $p->kg()), 2)])->values();

        return $this->ok(['total_kg' => $m->totalKg(), 'groups' => $byGroup]);
    }

    /** GET /unified-products/search?q&limit */
    public function searchProducts(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:100'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $products = Product::with(['nutritionalGroup', 'category.nutritionalGroup'])
            ->where('tenant_id', $request->user()->tenant_id)
            ->where('name', 'like', '%'.$data['q'].'%')
            ->orderBy('name')->limit($data['limit'] ?? 20)->get();

        return $this->ok($products->map(fn ($p) => $this->unified($p)));
    }

    /** GET /unified-products/{id} */
    public function product(Request $request, string $product): JsonResponse
    {
        $p = Product::with(['nutritionalGroup', 'category.nutritionalGroup'])
            ->where('tenant_id', $request->user()->tenant_id)->find($product);

        return $p ? $this->ok($this->unified($p)) : $this->fail(404, 'Producto no encontrado');
    }

    private function unified(Product $p): array
    {
        $g = $p->effectiveGroup();

        return [
            'id' => $p->id,
            'name' => $p->name,
            'brand' => $p->brand,
            'default_unit' => $p->unit,
            'weight_per_unit_kg' => $p->weight_per_unit_kg,
            'nutritional_group' => $g ? ['code' => $g->code, 'name' => $g->name] : null,
            'source' => 'catalog',
            'nutriments' => $p->nutriments ?? (object) [],
        ];
    }
}
