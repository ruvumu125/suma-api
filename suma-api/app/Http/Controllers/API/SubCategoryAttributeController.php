<?php

namespace App\Http\Controllers\API;

use App\Http\Resources\SubCategoryAttributeResource;
use App\Http\Resources\SubCategoryResource;
use App\Models\SubCategoryAttribute;
use App\Models\SubCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;


class SubCategoryAttributeController extends BaseController
{
    /**
     * Liste des attributs liés à une sous-catégorie
     */
    public function index(Request $request)
    {
        $subCategoryId = $request->query('sub_category_id');

        $query = SubCategoryAttribute::with('attribute');

        if ($subCategoryId) {
            $query->where('sub_category_id', $subCategoryId);
        }

        $data = $query->orderBy('sort_order')->get();

        return $this->sendResponse(
            SubCategoryAttributeResource::collection($data),
            'Sub-category attributes retrieved successfully.'
        );
    }

    public function getAll(Request $request)
    {
        $perPage = $request->query('per_page', 10);
        $search  = $request->query('search');

        $query = SubCategory::with([
            'attributes' => function ($q) {
                $q->orderBy('sub_category_attributes.sort_order');
            }
        ]);

        if ($search) {
            $query->where('name', 'LIKE', "%{$search}%");
        }

        $subCategories = $query->paginate($perPage);

        return $this->sendResponse([
            'sub_categories' => SubCategoryResource::collection($subCategories),
            'pagination' => [
                'total' => $subCategories->total(),
                'count' => $subCategories->count(),
                'per_page' => $subCategories->perPage(),
                'current_page' => $subCategories->currentPage(),
                'total_pages' => $subCategories->lastPage(),
            ]
        ], 'Sub-categories with attributes retrieved successfully.');
    }


    /**
     * Lier un attribut à une sous-catégorie
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'sub_category_id' => 'required|exists:sub_categories,id',
            'attribute_id' => 'required|exists:attributes,id',
            'is_required' => 'boolean',
            'is_visible' => 'boolean',
            'sort_order' => 'integer',
        ]);

        if ($validator->fails()) {
            return $this->sendError('Validation Error.', $validator->errors());
        }

        // Empêcher les doublons
        $exists = SubCategoryAttribute::where('sub_category_id', $request->sub_category_id)
            ->where('attribute_id', $request->attribute_id)
            ->exists();

        if ($exists) {
            return $this->sendError('This attribute is already linked to the sub-category.');
        }

        $subCategoryAttribute = SubCategoryAttribute::create([
            'sub_category_id' => $request->sub_category_id,
            'attribute_id' => $request->attribute_id,
            'is_required' => $request->is_required ?? false,
            'is_visible' => $request->is_visible ?? true,
            'sort_order' => $request->sort_order ?? 0,
        ]);

        return $this->sendResponse(
            new SubCategoryAttributeResource($subCategoryAttribute->load('attribute')),
            'Attribute linked to sub-category successfully.'
        );
    }

    public function storeMultiple(Request $request)
    {
        // 1️⃣ Validation
        $validated = $request->validate([
            'sub_category_id' => 'required|exists:sub_categories,id',
            'attributes' => 'required|array|min:1',
            'attributes.*.attribute_id' => 'required|exists:attributes,id',
            'attributes.*.is_required' => 'sometimes|boolean',
            'attributes.*.is_visible' => 'sometimes|boolean',
            'attributes.*.sort_order' => 'sometimes|integer',
        ]);

        $subCategoryId = $validated['sub_category_id'];
        $newAttributes = collect($validated['attributes']);

        DB::beginTransaction();

        try {
            // 2️⃣ Récupérer les attributs existants
            $existing = SubCategoryAttribute::withCount(['productsUsing'])
                ->where('sub_category_id', $subCategoryId)
                ->get()
                ->keyBy('attribute_id');

            $createdIds = [];

            // 3️⃣ Ajouter ou mettre à jour
            foreach ($newAttributes as $attr) {
                $attributeId = $attr['attribute_id'];
                $isRequired   = $attr['is_required'] ?? false;
                $isVisible    = $attr['is_visible'] ?? true;
                $sortOrder    = $attr['sort_order'] ?? 0;

                if ($existing->has($attributeId)) {
                    // Mettre à jour le lien existant
                    $existingAttr = $existing[$attributeId];
                    $existingAttr->update([
                        'is_required' => $isRequired,
                        'is_visible'  => $isVisible,
                        'sort_order'  => $sortOrder,
                    ]);
                    $createdIds[] = $existingAttr->id;
                } else {
                    // Créer un nouveau lien
                    $association = SubCategoryAttribute::create([
                        'sub_category_id' => $subCategoryId,
                        'attribute_id'    => $attributeId,
                        'is_required'     => $isRequired,
                        'is_visible'      => $isVisible,
                        'sort_order'      => $sortOrder,
                    ]);
                    $createdIds[] = $association->id;
                }
            }

            // 4️⃣ Supprimer les attributs existants qui ne sont pas dans le nouveau tableau ET non utilisés par des produits
            $toDelete = $existing->filter(function ($attr) use ($newAttributes) {
                $idsToKeep = $newAttributes->pluck('attribute_id')->toArray();
                return !in_array($attr->attribute_id, $idsToKeep) && $attr->products_using_count == 0;
            });

            foreach ($toDelete as $attr) {
                $attr->delete();
            }

            DB::commit();

            // 5️⃣ Récupérer et retourner
            $result = SubCategoryAttribute::with('attribute')
                ->where('sub_category_id', $subCategoryId)
                ->orderBy('sort_order')
                ->get();

            return $this->sendResponse(
                SubCategoryAttributeResource::collection($result),
                'Attributes successfully synchronized.'
            );

        } catch (\Exception $e) {
            DB::rollBack();
            return $this->sendError('Synchronization failed.', $e->getMessage(), 500);
        }
    }





    /**
     * Show by subcategories
     */
    public function showWithAttributes($id)
    {
        $subCategory = SubCategory::with([
            'attributes.attribute'
        ])->find($id);

        if (!$subCategory) {
            return $this->sendError('Sub-category not found.', [], 404);
        }

        return $this->sendResponse(
            new SubCategoryWithAttributesResource($subCategory),
            'Sub-category with attributes retrieved successfully.'
        );
    }



    public function getBySubCategory($subCategoryId)
    {
        $subCategory = SubCategory::with([
            'attributes.attribute.options'
        ])->findOrFail($subCategoryId);

        return SubCategoryAttributeResource::collection(
            $subCategory->attributes
                ->where('is_visible', true)
                ->sortBy('sort_order')
        );
    }

    public function getVariantAttributes($subCategoryId)
    {
        $attributes = SubCategoryAttribute::with([
                'attribute.options' => function ($q) {
                    $q->where('is_active', true)
                      ->orderBy('sort_order');
                }
            ])
            ->where('sub_category_id', $subCategoryId)
            ->where('is_visible', true)
            ->whereHas('attribute', function ($q) {
                $q->where('is_variant', true);
            })
            ->orderBy('sort_order')
            ->get();

        return $this->sendResponse(
            SubCategoryAttributeResource::collection($attributes),
            'Variant attributes retrieved successfully.'
        );
    }
    /**
     * Mise à jour de la configuration
     */
    public function update(Request $request, $id)
    {
        $subCategoryAttribute = SubCategoryAttribute::find($id);

        if (!$subCategoryAttribute) {
            return $this->sendError('Sub-category attribute not found.');
        }

        $validator = Validator::make($request->all(), [
            'is_required' => 'boolean',
            'is_visible' => 'boolean',
            'sort_order' => 'integer',
        ]);

        if ($validator->fails()) {
            return $this->sendError('Validation Error.', $validator->errors());
        }

        $subCategoryAttribute->update($request->only([
            'is_required',
            'is_visible',
            'sort_order',
        ]));

        return $this->sendResponse(
            new SubCategoryAttributeResource($subCategoryAttribute->load('attribute')),
            'Sub-category attribute updated successfully.'
        );
    }

    /**
     * Supprimer le lien
     */
    public function destroy($id)
    {
        $subCategoryAttribute = SubCategoryAttribute::find($id);

        if (!$subCategoryAttribute) {
            return $this->sendError('Sub-category attribute not found.');
        }

        $subCategoryAttribute->delete();

        return $this->sendResponse([], 'Sub-category attribute deleted successfully.');
    }
}
