import { queryParams, type RouteQueryOptions, type RouteDefinition } from './../../../../wayfinder'
/**
* @see \App\Http\Controllers\GlobalIssueController::index
 * @see app/Http/Controllers/GlobalIssueController.php:18
 * @route '/dashboard/issues'
 */
export const index = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(options),
    method: 'get',
})

index.definition = {
    methods: ["get","head"],
    url: '/dashboard/issues',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Http\Controllers\GlobalIssueController::index
 * @see app/Http/Controllers/GlobalIssueController.php:18
 * @route '/dashboard/issues'
 */
index.url = (options?: RouteQueryOptions) => {
    return index.definition.url + queryParams(options)
}

/**
* @see \App\Http\Controllers\GlobalIssueController::index
 * @see app/Http/Controllers/GlobalIssueController.php:18
 * @route '/dashboard/issues'
 */
index.get = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(options),
    method: 'get',
})
/**
* @see \App\Http\Controllers\GlobalIssueController::index
 * @see app/Http/Controllers/GlobalIssueController.php:18
 * @route '/dashboard/issues'
 */
index.head = (options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: index.url(options),
    method: 'head',
})
const GlobalIssueController = { index }

export default GlobalIssueController