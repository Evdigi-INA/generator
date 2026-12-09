<?php

namespace EvdigiIna\Generator\Http\Controllers;

use EvdigiIna\Generator\Enums\GeneratorType;
use EvdigiIna\Generator\Enums\GeneratorVariant;
use EvdigiIna\Generator\Exceptions\GeneratorRollbackException;
use EvdigiIna\Generator\Generators\GeneratorUtils;
use EvdigiIna\Generator\Generators\Services\GeneratorService;
use EvdigiIna\Generator\Http\Requests\StoreGeneratorRequest;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Bus\DispatchesJobs;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller as BaseController;
use Symfony\Component\HttpFoundation\Response;

class GeneratorController extends BaseController
{
    use AuthorizesRequests, DispatchesJobs, ValidatesRequests;

    public function __construct(public GeneratorService $generatorService)
    {
        //
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): View
    {
        return view('generator::create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreGeneratorRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $validated['source'] = 'web';

        // Normalize the variant on the request too, so generators that resolve it
        // via the request (isGenerateApi / checkGeneratorVariant) agree with those
        // reading $validated['generate_variant'].
        $validated['generate_variant'] = $validated['generate_variant'] ?? GeneratorVariant::DEFAULT->value;
        request()->merge(['generate_variant' => $validated['generate_variant']]);

        $checkFile = $this->generatorService->checkFilesAreSame($validated);

        if (count($checkFile) > 0) {
            return response()->json($checkFile, Response::HTTP_FORBIDDEN);
        }

        try {
            switch ($request->generate_type) {
                case GeneratorType::ALL->value:
                    $this->generatorService->generate($validated);
                    break;
                default:
                    $this->generatorService->onlyGenerateModelAndMigration($validated);
                    break;
            }
        } catch (GeneratorRollbackException $exception) {
            $status = $exception->reason === GeneratorRollbackException::REASON_PERMISSION_COLLISION
                ? Response::HTTP_CONFLICT
                : Response::HTTP_INTERNAL_SERVER_ERROR;

            return response()->json([
                'message' => $exception->getMessage(),
                'error_code' => $exception->reason,
                'rolled_back_files' => array_map('basename', $exception->createdFiles),
            ], $status);
        }

        $model = GeneratorUtils::setModelName($request->model, 'default');

        $route = $request->generate_type == GeneratorType::ALL->value
            ? (GeneratorUtils::isGenerateApi() ? 'api/'.GeneratorUtils::pluralKebabCase($model) : GeneratorUtils::pluralKebabCase($model))
            : request()->path().'/create';

        return response()->json([
            'message' => 'success',
            'route' => $route,
        ], Response::HTTP_CREATED);
    }

    /**
     * Get all sidebar menus on config by index.
     */
    public function getSidebarMenus(int $index): JsonResponse
    {
        $sidebar = $this->generatorService->getSidebarMenusByIndex($index);

        return response()->json($sidebar['menus'] ?? [], Response::HTTP_OK);
    }

    public function apiCreate(): View
    {
        return view('generator::api-create');
    }
}
