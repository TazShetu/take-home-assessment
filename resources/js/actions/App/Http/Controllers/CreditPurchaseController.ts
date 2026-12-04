import { queryParams, type RouteQueryOptions, type RouteDefinition, type RouteFormDefinition } from './../../../../wayfinder'
/**
* @see \App\Http\Controllers\CreditPurchaseController::__invoke
 * @see app/Http/Controllers/CreditPurchaseController.php:17
 * @route '/credits/purchases'
 */
const CreditPurchaseController = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: CreditPurchaseController.url(options),
    method: 'post',
})

CreditPurchaseController.definition = {
    methods: ["post"],
    url: '/credits/purchases',
} satisfies RouteDefinition<["post"]>

/**
* @see \App\Http\Controllers\CreditPurchaseController::__invoke
 * @see app/Http/Controllers/CreditPurchaseController.php:17
 * @route '/credits/purchases'
 */
CreditPurchaseController.url = (options?: RouteQueryOptions) => {
    return CreditPurchaseController.definition.url + queryParams(options)
}

/**
* @see \App\Http\Controllers\CreditPurchaseController::__invoke
 * @see app/Http/Controllers/CreditPurchaseController.php:17
 * @route '/credits/purchases'
 */
CreditPurchaseController.post = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: CreditPurchaseController.url(options),
    method: 'post',
})

    /**
* @see \App\Http\Controllers\CreditPurchaseController::__invoke
 * @see app/Http/Controllers/CreditPurchaseController.php:17
 * @route '/credits/purchases'
 */
    const CreditPurchaseControllerForm = (options?: RouteQueryOptions): RouteFormDefinition<'post'> => ({
        action: CreditPurchaseController.url(options),
        method: 'post',
    })

            /**
* @see \App\Http\Controllers\CreditPurchaseController::__invoke
 * @see app/Http/Controllers/CreditPurchaseController.php:17
 * @route '/credits/purchases'
 */
        CreditPurchaseControllerForm.post = (options?: RouteQueryOptions): RouteFormDefinition<'post'> => ({
            action: CreditPurchaseController.url(options),
            method: 'post',
        })
    
    CreditPurchaseController.form = CreditPurchaseControllerForm
export default CreditPurchaseController