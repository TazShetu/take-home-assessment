import { queryParams, type RouteQueryOptions, type RouteDefinition, type RouteFormDefinition } from './../../wayfinder'
/**
* @see \App\Http\Controllers\GenerationController::create
 * @see app/Http/Controllers/GenerationController.php:48
 * @route '/generate'
 */
export const create = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: create.url(options),
    method: 'get',
})

create.definition = {
    methods: ["get","head"],
    url: '/generate',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Http\Controllers\GenerationController::create
 * @see app/Http/Controllers/GenerationController.php:48
 * @route '/generate'
 */
create.url = (options?: RouteQueryOptions) => {
    return create.definition.url + queryParams(options)
}

/**
* @see \App\Http\Controllers\GenerationController::create
 * @see app/Http/Controllers/GenerationController.php:48
 * @route '/generate'
 */
create.get = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: create.url(options),
    method: 'get',
})
/**
* @see \App\Http\Controllers\GenerationController::create
 * @see app/Http/Controllers/GenerationController.php:48
 * @route '/generate'
 */
create.head = (options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: create.url(options),
    method: 'head',
})

    /**
* @see \App\Http\Controllers\GenerationController::create
 * @see app/Http/Controllers/GenerationController.php:48
 * @route '/generate'
 */
    const createForm = (options?: RouteQueryOptions): RouteFormDefinition<'get'> => ({
        action: create.url(options),
        method: 'get',
    })

            /**
* @see \App\Http\Controllers\GenerationController::create
 * @see app/Http/Controllers/GenerationController.php:48
 * @route '/generate'
 */
        createForm.get = (options?: RouteQueryOptions): RouteFormDefinition<'get'> => ({
            action: create.url(options),
            method: 'get',
        })
            /**
* @see \App\Http\Controllers\GenerationController::create
 * @see app/Http/Controllers/GenerationController.php:48
 * @route '/generate'
 */
        createForm.head = (options?: RouteQueryOptions): RouteFormDefinition<'get'> => ({
            action: create.url({
                        [options?.mergeQuery ? 'mergeQuery' : 'query']: {
                            _method: 'HEAD',
                            ...(options?.query ?? options?.mergeQuery ?? {}),
                        }
                    }),
            method: 'get',
        })
    
    create.form = createForm
/**
* @see \App\Http\Controllers\GenerationController::index
 * @see app/Http/Controllers/GenerationController.php:28
 * @route '/generations'
 */
export const index = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(options),
    method: 'get',
})

index.definition = {
    methods: ["get","head"],
    url: '/generations',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Http\Controllers\GenerationController::index
 * @see app/Http/Controllers/GenerationController.php:28
 * @route '/generations'
 */
index.url = (options?: RouteQueryOptions) => {
    return index.definition.url + queryParams(options)
}

/**
* @see \App\Http\Controllers\GenerationController::index
 * @see app/Http/Controllers/GenerationController.php:28
 * @route '/generations'
 */
index.get = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(options),
    method: 'get',
})
/**
* @see \App\Http\Controllers\GenerationController::index
 * @see app/Http/Controllers/GenerationController.php:28
 * @route '/generations'
 */
index.head = (options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: index.url(options),
    method: 'head',
})

    /**
* @see \App\Http\Controllers\GenerationController::index
 * @see app/Http/Controllers/GenerationController.php:28
 * @route '/generations'
 */
    const indexForm = (options?: RouteQueryOptions): RouteFormDefinition<'get'> => ({
        action: index.url(options),
        method: 'get',
    })

            /**
* @see \App\Http\Controllers\GenerationController::index
 * @see app/Http/Controllers/GenerationController.php:28
 * @route '/generations'
 */
        indexForm.get = (options?: RouteQueryOptions): RouteFormDefinition<'get'> => ({
            action: index.url(options),
            method: 'get',
        })
            /**
* @see \App\Http\Controllers\GenerationController::index
 * @see app/Http/Controllers/GenerationController.php:28
 * @route '/generations'
 */
        indexForm.head = (options?: RouteQueryOptions): RouteFormDefinition<'get'> => ({
            action: index.url({
                        [options?.mergeQuery ? 'mergeQuery' : 'query']: {
                            _method: 'HEAD',
                            ...(options?.query ?? options?.mergeQuery ?? {}),
                        }
                    }),
            method: 'get',
        })
    
    index.form = indexForm
/**
* @see \App\Http\Controllers\GenerationController::store
 * @see app/Http/Controllers/GenerationController.php:61
 * @route '/generations'
 */
export const store = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(options),
    method: 'post',
})

store.definition = {
    methods: ["post"],
    url: '/generations',
} satisfies RouteDefinition<["post"]>

/**
* @see \App\Http\Controllers\GenerationController::store
 * @see app/Http/Controllers/GenerationController.php:61
 * @route '/generations'
 */
store.url = (options?: RouteQueryOptions) => {
    return store.definition.url + queryParams(options)
}

/**
* @see \App\Http\Controllers\GenerationController::store
 * @see app/Http/Controllers/GenerationController.php:61
 * @route '/generations'
 */
store.post = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(options),
    method: 'post',
})

    /**
* @see \App\Http\Controllers\GenerationController::store
 * @see app/Http/Controllers/GenerationController.php:61
 * @route '/generations'
 */
    const storeForm = (options?: RouteQueryOptions): RouteFormDefinition<'post'> => ({
        action: store.url(options),
        method: 'post',
    })

            /**
* @see \App\Http\Controllers\GenerationController::store
 * @see app/Http/Controllers/GenerationController.php:61
 * @route '/generations'
 */
        storeForm.post = (options?: RouteQueryOptions): RouteFormDefinition<'post'> => ({
            action: store.url(options),
            method: 'post',
        })
    
    store.form = storeForm
/**
* @see \App\Http\Controllers\GenerationEstimateController::__invoke
 * @see app/Http/Controllers/GenerationEstimateController.php:19
 * @route '/generations/estimate'
 */
export const estimate = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: estimate.url(options),
    method: 'post',
})

estimate.definition = {
    methods: ["post"],
    url: '/generations/estimate',
} satisfies RouteDefinition<["post"]>

/**
* @see \App\Http\Controllers\GenerationEstimateController::__invoke
 * @see app/Http/Controllers/GenerationEstimateController.php:19
 * @route '/generations/estimate'
 */
estimate.url = (options?: RouteQueryOptions) => {
    return estimate.definition.url + queryParams(options)
}

/**
* @see \App\Http\Controllers\GenerationEstimateController::__invoke
 * @see app/Http/Controllers/GenerationEstimateController.php:19
 * @route '/generations/estimate'
 */
estimate.post = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: estimate.url(options),
    method: 'post',
})

    /**
* @see \App\Http\Controllers\GenerationEstimateController::__invoke
 * @see app/Http/Controllers/GenerationEstimateController.php:19
 * @route '/generations/estimate'
 */
    const estimateForm = (options?: RouteQueryOptions): RouteFormDefinition<'post'> => ({
        action: estimate.url(options),
        method: 'post',
    })

            /**
* @see \App\Http\Controllers\GenerationEstimateController::__invoke
 * @see app/Http/Controllers/GenerationEstimateController.php:19
 * @route '/generations/estimate'
 */
        estimateForm.post = (options?: RouteQueryOptions): RouteFormDefinition<'post'> => ({
            action: estimate.url(options),
            method: 'post',
        })
    
    estimate.form = estimateForm
const generations = {
    create: Object.assign(create, create),
index: Object.assign(index, index),
store: Object.assign(store, store),
estimate: Object.assign(estimate, estimate),
}

export default generations