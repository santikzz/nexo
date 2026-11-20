import { queryParams, type RouteQueryOptions, type RouteDefinition } from './../../wayfinder'
/**
* @see \App\Http\Controllers\GlobalInvoiceController::index
 * @see app/Http/Controllers/GlobalInvoiceController.php:19
 * @route '/dashboard/invoices'
 */
export const index = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(options),
    method: 'get',
})

index.definition = {
    methods: ["get","head"],
    url: '/dashboard/invoices',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Http\Controllers\GlobalInvoiceController::index
 * @see app/Http/Controllers/GlobalInvoiceController.php:19
 * @route '/dashboard/invoices'
 */
index.url = (options?: RouteQueryOptions) => {
    return index.definition.url + queryParams(options)
}

/**
* @see \App\Http\Controllers\GlobalInvoiceController::index
 * @see app/Http/Controllers/GlobalInvoiceController.php:19
 * @route '/dashboard/invoices'
 */
index.get = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(options),
    method: 'get',
})
/**
* @see \App\Http\Controllers\GlobalInvoiceController::index
 * @see app/Http/Controllers/GlobalInvoiceController.php:19
 * @route '/dashboard/invoices'
 */
index.head = (options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: index.url(options),
    method: 'head',
})

/**
* @see \App\Http\Controllers\GlobalInvoiceController::summary
 * @see app/Http/Controllers/GlobalInvoiceController.php:31
 * @route '/dashboard/invoices/summary'
 */
export const summary = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: summary.url(options),
    method: 'get',
})

summary.definition = {
    methods: ["get","head"],
    url: '/dashboard/invoices/summary',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Http\Controllers\GlobalInvoiceController::summary
 * @see app/Http/Controllers/GlobalInvoiceController.php:31
 * @route '/dashboard/invoices/summary'
 */
summary.url = (options?: RouteQueryOptions) => {
    return summary.definition.url + queryParams(options)
}

/**
* @see \App\Http\Controllers\GlobalInvoiceController::summary
 * @see app/Http/Controllers/GlobalInvoiceController.php:31
 * @route '/dashboard/invoices/summary'
 */
summary.get = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: summary.url(options),
    method: 'get',
})
/**
* @see \App\Http\Controllers\GlobalInvoiceController::summary
 * @see app/Http/Controllers/GlobalInvoiceController.php:31
 * @route '/dashboard/invoices/summary'
 */
summary.head = (options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: summary.url(options),
    method: 'head',
})
const invoices = {
    index: Object.assign(index, index),
summary: Object.assign(summary, summary),
}

export default invoices