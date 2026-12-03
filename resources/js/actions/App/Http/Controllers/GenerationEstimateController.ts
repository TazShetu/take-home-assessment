import { queryParams, type RouteQueryOptions, type RouteDefinition, type RouteFormDefinition } from './../../../../wayfinder'
/**
* @see \App\Http\Controllers\GenerationEstimateController::__invoke
 * @see app/Http/Controllers/GenerationEstimateController.php:19
 * @route '/generations/estimate'
 */
const GenerationEstimateController = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: GenerationEstimateController.url(options),
    method: 'post',
})

GenerationEstimateController.definition = {
    methods: ["post"],
    url: '/generations/estimate',
} satisfies RouteDefinition<["post"]>

/**
* @see \App\Http\Controllers\GenerationEstimateController::__invoke
 * @see app/Http/Controllers/GenerationEstimateController.php:19
 * @route '/generations/estimate'
 */
GenerationEstimateController.url = (options?: RouteQueryOptions) => {
    return GenerationEstimateController.definition.url + queryParams(options)
}

/**
* @see \App\Http\Controllers\GenerationEstimateController::__invoke
 * @see app/Http/Controllers/GenerationEstimateController.php:19
 * @route '/generations/estimate'
 */
GenerationEstimateController.post = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: GenerationEstimateController.url(options),
    method: 'post',
})

    /**
* @see \App\Http\Controllers\GenerationEstimateController::__invoke
 * @see app/Http/Controllers/GenerationEstimateController.php:19
 * @route '/generations/estimate'
 */
    const GenerationEstimateControllerForm = (options?: RouteQueryOptions): RouteFormDefinition<'post'> => ({
        action: GenerationEstimateController.url(options),
        method: 'post',
    })

            /**
* @see \App\Http\Controllers\GenerationEstimateController::__invoke
 * @see app/Http/Controllers/GenerationEstimateController.php:19
 * @route '/generations/estimate'
 */
        GenerationEstimateControllerForm.post = (options?: RouteQueryOptions): RouteFormDefinition<'post'> => ({
            action: GenerationEstimateController.url(options),
            method: 'post',
        })
    
    GenerationEstimateController.form = GenerationEstimateControllerForm
export default GenerationEstimateController