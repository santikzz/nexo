import { queryParams, type RouteQueryOptions, type RouteDefinition, applyUrlDefaults } from './../../wayfinder'
/**
* @see \App\Http\Controllers\TimesheetController::index
 * @see app/Http/Controllers/TimesheetController.php:28
 * @route '/dashboard/timesheet'
 */
export const index = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(options),
    method: 'get',
})

index.definition = {
    methods: ["get","head"],
    url: '/dashboard/timesheet',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Http\Controllers\TimesheetController::index
 * @see app/Http/Controllers/TimesheetController.php:28
 * @route '/dashboard/timesheet'
 */
index.url = (options?: RouteQueryOptions) => {
    return index.definition.url + queryParams(options)
}

/**
* @see \App\Http\Controllers\TimesheetController::index
 * @see app/Http/Controllers/TimesheetController.php:28
 * @route '/dashboard/timesheet'
 */
index.get = (options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(options),
    method: 'get',
})
/**
* @see \App\Http\Controllers\TimesheetController::index
 * @see app/Http/Controllers/TimesheetController.php:28
 * @route '/dashboard/timesheet'
 */
index.head = (options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: index.url(options),
    method: 'head',
})

/**
* @see \App\Http\Controllers\TimesheetController::show
 * @see app/Http/Controllers/TimesheetController.php:50
 * @route '/dashboard/timesheet/{user}'
 */
export const show = (args: { user: string | { uuid: string } } | [user: string | { uuid: string } ] | string | { uuid: string }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: show.url(args, options),
    method: 'get',
})

show.definition = {
    methods: ["get","head"],
    url: '/dashboard/timesheet/{user}',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Http\Controllers\TimesheetController::show
 * @see app/Http/Controllers/TimesheetController.php:50
 * @route '/dashboard/timesheet/{user}'
 */
show.url = (args: { user: string | { uuid: string } } | [user: string | { uuid: string } ] | string | { uuid: string }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { user: args }
    }

            if (typeof args === 'object' && !Array.isArray(args) && 'uuid' in args) {
            args = { user: args.uuid }
        }
    
    if (Array.isArray(args)) {
        args = {
                    user: args[0],
                }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
                        user: typeof args.user === 'object'
                ? args.user.uuid
                : args.user,
                }

    return show.definition.url
            .replace('{user}', parsedArgs.user.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Http\Controllers\TimesheetController::show
 * @see app/Http/Controllers/TimesheetController.php:50
 * @route '/dashboard/timesheet/{user}'
 */
show.get = (args: { user: string | { uuid: string } } | [user: string | { uuid: string } ] | string | { uuid: string }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: show.url(args, options),
    method: 'get',
})
/**
* @see \App\Http\Controllers\TimesheetController::show
 * @see app/Http/Controllers/TimesheetController.php:50
 * @route '/dashboard/timesheet/{user}'
 */
show.head = (args: { user: string | { uuid: string } } | [user: string | { uuid: string } ] | string | { uuid: string }, options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: show.url(args, options),
    method: 'head',
})
const timesheet = {
    index: Object.assign(index, index),
show: Object.assign(show, show),
}

export default timesheet