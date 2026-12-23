<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateLocaleRequest;
use App\Models\User;
use App\Transformers\UserTransformer;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\App;

class UpdateLocaleController extends Controller
{
    /**
     * Persist the authenticated user's preferred UI locale across devices.
     */
    public function __invoke(UpdateLocaleRequest $request): JsonResponse
    {
        $locale = (string) $request->validated('locale');

        /** @var User $user */
        $user = $request->user();
        $user->forceFill(['locale' => $locale])->save();

        App::setLocale($locale);

        return response()->json([
            'locale' => $locale,
            'user' => UserTransformer::item($user->load('profile')),
        ]);
    }
}
