<?php

namespace EvdigiIna\Generator\Http\Controllers;

use EvdigiIna\Generator\Enums\GeneratorType;
use EvdigiIna\Generator\Enums\GeneratorVariant;
use EvdigiIna\Generator\Exceptions\GeneratorRollbackException;
use EvdigiIna\Generator\Generators\GeneratorUtils;
use EvdigiIna\Generator\Generators\Services\GeneratorService;
use EvdigiIna\Generator\Http\Requests\StoreSimpleGeneratorRequest;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class SimpleGeneratorController extends Controller
{
    public function __construct(protected GeneratorService $generatorService)
    {
        //
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): View
    {
        return view('generator::simple-create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreSimpleGeneratorRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $validated['is_simple_generator'] = true;
        $validated['source'] = 'web';

        // Normalize the variant so the generators that read it from the request
        // (isGenerateApi / checkGeneratorVariant) agree with those reading
        // $validated['generate_variant']. Before this, the forced DEFAULT below
        // made the two diverge whenever the simple form's API variant was chosen.
        $validated['generate_variant'] = $validated['generate_variant'] ?? GeneratorVariant::DEFAULT->value;
        request()->merge(['generate_variant' => $validated['generate_variant']]);

        $checkFile = $this->generatorService->checkFilesAreSame($validated);

        if (count($checkFile) > 0) {
            return response()->json($checkFile, 403);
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
}
