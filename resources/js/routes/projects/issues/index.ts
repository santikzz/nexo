import { queryParams, type RouteQueryOptions, type RouteDefinition, applyUrlDefaults } from './../../../wayfinder'
import comments from './comments'
/**
* @see \App\Http\Controllers\IssueController::index
 * @see app/Http/Controllers/IssueController.php:23
 * @route '/dashboard/projects/{project}/issues'
 */
export const index = (args: { project: string | { uuid: string } } | [project: string | { uuid: string } ] | string | { uuid: string }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(args, options),
    method: 'get',
})

index.definition = {
    methods: ["get","head"],
    url: '/dashboard/projects/{project}/issues',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Http\Controllers\IssueController::index
 * @see app/Http/Controllers/IssueController.php:23
 * @route '/dashboard/projects/{project}/issues'
 */
index.url = (args: { project: string | { uuid: string } } | [project: string | { uuid: string } ] | string | { uuid: string }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { project: args }
    }

            if (typeof args === 'object' && !Array.isArray(args) && 'uuid' in args) {
            args = { project: args.uuid }
        }
    
    if (Array.isArray(args)) {
        args = {
                    project: args[0],
                }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
                        project: typeof args.project === 'object'
                ? args.project.uuid
                : args.project,
                }

    return index.definition.url
            .replace('{project}', parsedArgs.project.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Http\Controllers\IssueController::index
 * @see app/Http/Controllers/IssueController.php:23
 * @route '/dashboard/projects/{project}/issues'
 */
index.get = (args: { project: string | { uuid: string } } | [project: string | { uuid: string } ] | string | { uuid: string }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(args, options),
    method: 'get',
})
/**
* @see \App\Http\Controllers\IssueController::index
 * @see app/Http/Controllers/IssueController.php:23
 * @route '/dashboard/projects/{project}/issues'
 */
index.head = (args: { project: string | { uuid: string } } | [project: string | { uuid: string } ] | string | { uuid: string }, options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: index.url(args, options),
    method: 'head',
})

/**
* @see \App\Http\Controllers\IssueController::store
 * @see app/Http/Controllers/IssueController.php:44
 * @route '/dashboard/projects/{project}/issues'
 */
export const store = (args: { project: string | { uuid: string } } | [project: string | { uuid: string } ] | string | { uuid: string }, options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(args, options),
    method: 'post',
})

store.definition = {
    methods: ["post"],
    url: '/dashboard/projects/{project}/issues',
} satisfies RouteDefinition<["post"]>

/**
* @see \App\Http\Controllers\IssueController::store
 * @see app/Http/Controllers/IssueController.php:44
 * @route '/dashboard/projects/{project}/issues'
 */
store.url = (args: { project: string | { uuid: string } } | [project: string | { uuid: string } ] | string | { uuid: string }, options?: RouteQueryOptions) => {
    if (typeof args === 'string' || typeof args === 'number') {
        args = { project: args }
    }

            if (typeof args === 'object' && !Array.isArray(args) && 'uuid' in args) {
            args = { project: args.uuid }
        }
    
    if (Array.isArray(args)) {
        args = {
                    project: args[0],
                }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
                        project: typeof args.project === 'object'
                ? args.project.uuid
                : args.project,
                }

    return store.definition.url
            .replace('{project}', parsedArgs.project.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Http\Controllers\IssueController::store
 * @see app/Http/Controllers/IssueController.php:44
 * @route '/dashboard/projects/{project}/issues'
 */
store.post = (args: { project: string | { uuid: string } } | [project: string | { uuid: string } ] | string | { uuid: string }, options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(args, options),
    method: 'post',
})

/**
* @see \App\Http\Controllers\IssueController::update
 * @see app/Http/Controllers/IssueController.php:67
 * @route '/dashboard/projects/{project}/issues/{issue}'
 */
export const update = (args: { project: string | { uuid: string }, issue: string | { uuid: string } } | [project: string | { uuid: string }, issue: string | { uuid: string } ], options?: RouteQueryOptions): RouteDefinition<'put'> => ({
    url: update.url(args, options),
    method: 'put',
})

update.definition = {
    methods: ["put"],
    url: '/dashboard/projects/{project}/issues/{issue}',
} satisfies RouteDefinition<["put"]>

/**
* @see \App\Http\Controllers\IssueController::update
 * @see app/Http/Controllers/IssueController.php:67
 * @route '/dashboard/projects/{project}/issues/{issue}'
 */
update.url = (args: { project: string | { uuid: string }, issue: string | { uuid: string } } | [project: string | { uuid: string }, issue: string | { uuid: string } ], options?: RouteQueryOptions) => {
    if (Array.isArray(args)) {
        args = {
                    project: args[0],
                    issue: args[1],
                }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
                        project: typeof args.project === 'object'
                ? args.project.uuid
                : args.project,
                                issue: typeof args.issue === 'object'
                ? args.issue.uuid
                : args.issue,
                }

    return update.definition.url
            .replace('{project}', parsedArgs.project.toString())
            .replace('{issue}', parsedArgs.issue.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Http\Controllers\IssueController::update
 * @see app/Http/Controllers/IssueController.php:67
 * @route '/dashboard/projects/{project}/issues/{issue}'
 */
update.put = (args: { project: string | { uuid: string }, issue: string | { uuid: string } } | [project: string | { uuid: string }, issue: string | { uuid: string } ], options?: RouteQueryOptions): RouteDefinition<'put'> => ({
    url: update.url(args, options),
    method: 'put',
})

/**
* @see \App\Http\Controllers\IssueController::destroy
 * @see app/Http/Controllers/IssueController.php:86
 * @route '/dashboard/projects/{project}/issues/{issue}'
 */
export const destroy = (args: { project: string | { uuid: string }, issue: string | { uuid: string } } | [project: string | { uuid: string }, issue: string | { uuid: string } ], options?: RouteQueryOptions): RouteDefinition<'delete'> => ({
    url: destroy.url(args, options),
    method: 'delete',
})

destroy.definition = {
    methods: ["delete"],
    url: '/dashboard/projects/{project}/issues/{issue}',
} satisfies RouteDefinition<["delete"]>

/**
* @see \App\Http\Controllers\IssueController::destroy
 * @see app/Http/Controllers/IssueController.php:86
 * @route '/dashboard/projects/{project}/issues/{issue}'
 */
destroy.url = (args: { project: string | { uuid: string }, issue: string | { uuid: string } } | [project: string | { uuid: string }, issue: string | { uuid: string } ], options?: RouteQueryOptions) => {
    if (Array.isArray(args)) {
        args = {
                    project: args[0],
                    issue: args[1],
                }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
                        project: typeof args.project === 'object'
                ? args.project.uuid
                : args.project,
                                issue: typeof args.issue === 'object'
                ? args.issue.uuid
                : args.issue,
                }

    return destroy.definition.url
            .replace('{project}', parsedArgs.project.toString())
            .replace('{issue}', parsedArgs.issue.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Http\Controllers\IssueController::destroy
 * @see app/Http/Controllers/IssueController.php:86
 * @route '/dashboard/projects/{project}/issues/{issue}'
 */
destroy.delete = (args: { project: string | { uuid: string }, issue: string | { uuid: string } } | [project: string | { uuid: string }, issue: string | { uuid: string } ], options?: RouteQueryOptions): RouteDefinition<'delete'> => ({
    url: destroy.url(args, options),
    method: 'delete',
})
const issues = {
    index: Object.assign(index, index),
store: Object.assign(store, store),
update: Object.assign(update, update),
destroy: Object.assign(destroy, destroy),
comments: Object.assign(comments, comments),
}

export default issues