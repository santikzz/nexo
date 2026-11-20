import { queryParams, type RouteQueryOptions, type RouteDefinition } from './../../../../wayfinder'
/**
* @see \App\Http\Controllers\ChunkedFileUploadController::initialize
 * @see app/Http/Controllers/ChunkedFileUploadController.php:19
 * @route '/api/v1/upload/initialize'
 */
export const initialize = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: initialize.url(options),
    method: 'post',
})

initialize.definition = {
    methods: ["post"],
    url: '/api/v1/upload/initialize',
} satisfies RouteDefinition<["post"]>

/**
* @see \App\Http\Controllers\ChunkedFileUploadController::initialize
 * @see app/Http/Controllers/ChunkedFileUploadController.php:19
 * @route '/api/v1/upload/initialize'
 */
initialize.url = (options?: RouteQueryOptions) => {
    return initialize.definition.url + queryParams(options)
}

/**
* @see \App\Http\Controllers\ChunkedFileUploadController::initialize
 * @see app/Http/Controllers/ChunkedFileUploadController.php:19
 * @route '/api/v1/upload/initialize'
 */
initialize.post = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: initialize.url(options),
    method: 'post',
})

/**
* @see \App\Http\Controllers\ChunkedFileUploadController::upload
 * @see app/Http/Controllers/ChunkedFileUploadController.php:66
 * @route '/api/v1/upload/upload'
 */
export const upload = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: upload.url(options),
    method: 'post',
})

upload.definition = {
    methods: ["post"],
    url: '/api/v1/upload/upload',
} satisfies RouteDefinition<["post"]>

/**
* @see \App\Http\Controllers\ChunkedFileUploadController::upload
 * @see app/Http/Controllers/ChunkedFileUploadController.php:66
 * @route '/api/v1/upload/upload'
 */
upload.url = (options?: RouteQueryOptions) => {
    return upload.definition.url + queryParams(options)
}

/**
* @see \App\Http\Controllers\ChunkedFileUploadController::upload
 * @see app/Http/Controllers/ChunkedFileUploadController.php:66
 * @route '/api/v1/upload/upload'
 */
upload.post = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: upload.url(options),
    method: 'post',
})

/**
* @see \App\Http\Controllers\ChunkedFileUploadController::status
 * @see app/Http/Controllers/ChunkedFileUploadController.php:149
 * @route '/api/v1/upload/status'
 */
export const status = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: status.url(options),
    method: 'post',
})

status.definition = {
    methods: ["post"],
    url: '/api/v1/upload/status',
} satisfies RouteDefinition<["post"]>

/**
* @see \App\Http\Controllers\ChunkedFileUploadController::status
 * @see app/Http/Controllers/ChunkedFileUploadController.php:149
 * @route '/api/v1/upload/status'
 */
status.url = (options?: RouteQueryOptions) => {
    return status.definition.url + queryParams(options)
}

/**
* @see \App\Http\Controllers\ChunkedFileUploadController::status
 * @see app/Http/Controllers/ChunkedFileUploadController.php:149
 * @route '/api/v1/upload/status'
 */
status.post = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: status.url(options),
    method: 'post',
})

/**
* @see \App\Http\Controllers\ChunkedFileUploadController::abort
 * @see app/Http/Controllers/ChunkedFileUploadController.php:183
 * @route '/api/v1/upload/abort'
 */
export const abort = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: abort.url(options),
    method: 'post',
})

abort.definition = {
    methods: ["post"],
    url: '/api/v1/upload/abort',
} satisfies RouteDefinition<["post"]>

/**
* @see \App\Http\Controllers\ChunkedFileUploadController::abort
 * @see app/Http/Controllers/ChunkedFileUploadController.php:183
 * @route '/api/v1/upload/abort'
 */
abort.url = (options?: RouteQueryOptions) => {
    return abort.definition.url + queryParams(options)
}

/**
* @see \App\Http\Controllers\ChunkedFileUploadController::abort
 * @see app/Http/Controllers/ChunkedFileUploadController.php:183
 * @route '/api/v1/upload/abort'
 */
abort.post = (options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: abort.url(options),
    method: 'post',
})
const ChunkedFileUploadController = { initialize, upload, status, abort }

export default ChunkedFileUploadController