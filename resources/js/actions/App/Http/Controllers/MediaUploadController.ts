import { queryParams, type RouteQueryOptions, type RouteDefinition } from './../../../../wayfinder'
/**
* @see \App\Http\Controllers\MediaUploadController::store
 * @see app/Http/Controllers/MediaUploadController.php:15
 * @route '/dashboard/media/upload'
 */
export const store = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(options),
    method: 'post',
})

store.definition = {
    methods: ["post"],
    url: '/dashboard/media/upload',
} satisfies RouteDefinition<["post"]>

/**
* @see \App\Http\Controllers\MediaUploadController::store
 * @see app/Http/Controllers/MediaUploadController.php:15
 * @route '/dashboard/media/upload'
 */
store.url = (options?: RouteQueryOptions) => {
    return store.definition.url + queryParams(options)
}

/**
* @see \App\Http\Controllers\MediaUploadController::store
 * @see app/Http/Controllers/MediaUploadController.php:15
 * @route '/dashboard/media/upload'
 */
store.post = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(options),
    method: 'post',
})
const MediaUploadController = { store }

export default MediaUploadController