import { queryParams, type RouteQueryOptions, type RouteDefinition, type RouteFormDefinition } from './../../../wayfinder'
/**
* @see \App\Http\Controllers\CreditPurchaseController::__invoke
 * @see app/Http/Controllers/CreditPurchaseController.php:17
 * @route '/credits/purchases'
 */
export const store = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(options),
    method: 'post',
})

store.definition = {
    methods: ["post"],
    url: '/credits/purchases',
} satisfies RouteDefinition<["post"]>

/**
* @see \App\Http\Controllers\CreditPurchaseController::__invoke
 * @see app/Http/Controllers/CreditPurchaseController.php:17
 * @route '/credits/purchases'
 */
store.url = (options?: RouteQueryOptions) => {
    return store.definition.url + queryParams(options)
}

/**
* @see \App\Http\Controllers\CreditPurchaseController::__invoke
 * @see app/Http/Controllers/CreditPurchaseController.php:17
 * @route '/credits/purchases'
 */
store.post = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(options),
    method: 'post',
})

    /**
* @see \App\Http\Controllers\CreditPurchaseController::__invoke
 * @see app/Http/Controllers/CreditPurchaseController.php:17
 * @route '/credits/purchases'
 */
    const storeForm = (options?: RouteQueryOptions): RouteFormDefinition<'post'> => ({
        action: store.url(options),
        method: 'post',
    })

            /**
* @see \App\Http\Controllers\CreditPurchaseController::__invoke
 * @see app/Http/Controllers/CreditPurchaseController.php:17
 * @route '/credits/purchases'
 */
        storeForm.post = (options?: RouteQueryOptions): RouteFormDefinition<'post'> => ({
            action: store.url(options),
            method: 'post',
        })
    
    store.form = storeForm
const purchases = {
    store: Object.assign(store, store),
}

export default purchases