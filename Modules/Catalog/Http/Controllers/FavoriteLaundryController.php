<?php

namespace Modules\Catalog\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Modules\Catalog\Http\Resources\LaundryResource;
use Modules\Catalog\Models\Favorite;
use Modules\Catalog\Models\Laundry;

class FavoriteLaundryController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $laundries = Laundry::query()
            ->select('laundries.*')
            ->join('favorites', 'favorites.laundry_id', '=', 'laundries.id')
            ->where('favorites.user_id', $request->user()->id)
            ->where('laundries.status', 'approved')
            ->orderByDesc('favorites.created_at')
            ->paginate(15);

        return LaundryResource::collection($laundries);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'laundry_id' => [
                'required', 'integer',
                Rule::exists('laundries', 'id')->where('status', 'approved'),
            ],
        ]);

        $favorite = Favorite::query()->firstOrCreate([
            'user_id' => $request->user()->id,
            'laundry_id' => $data['laundry_id'],
        ]);

        return response()->json(['data' => ['id' => $favorite->id, 'laundry_id' => $favorite->laundry_id]], $favorite->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(Request $request, Laundry $laundry): Response
    {
        Favorite::query()
            ->where('user_id', $request->user()->id)
            ->where('laundry_id', $laundry->id)
            ->delete();

        return response()->noContent();
    }
}
