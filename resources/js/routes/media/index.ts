import { queryParams, type RouteQueryOptions, type RouteDefinition } from './../../wayfinder'
/**
* @see \App\Http\Controllers\MediaUploadController::upload
 * @see app/Http/Controllers/MediaUploadController.php:15
 * @route '/dashboard/media/upload'
 */
export const upload = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: upload.url(options),
    method: 'post',
})

upload.definition = {
    methods: ["post"],
    url: '/dashboard/media/upload',
} satisfies RouteDefinition<["post"]>

/**
* @see \App\Http\Controllers\MediaUploadController::upload
 * @see app/Http/Controllers/MediaUploadController.php:15
 * @route '/dashboard/media/upload'
 */
upload.url = (options?: RouteQueryOptions) => {
    return upload.definition.url + queryParams(options)
}

/**
* @see \App\Http\Controllers\MediaUploadController::upload
 * @see app/Http/Controllers/MediaUploadController.php:15
 * @route '/dashboard/media/upload'
 */
upload.post = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: upload.url(options),
    method: 'post',
})
const media = {
    upload: Object.assign(upload, upload),
}

export default media