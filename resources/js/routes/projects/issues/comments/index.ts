import { queryParams, type RouteQueryOptions, type RouteDefinition, applyUrlDefaults } from './../../../../wayfinder'
/**
* @see \App\Http\Controllers\IssueController::store
 * @see app/Http/Controllers/IssueController.php:95
 * @route '/dashboard/projects/{project}/issues/{issue}/comments'
 */
export const store = (args: { project: string | { uuid: string }, issue: string | { uuid: string } } | [project: string | { uuid: string }, issue: string | { uuid: string } ], options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(args, options),
    method: 'post',
})

store.definition = {
    methods: ["post"],
    url: '/dashboard/projects/{project}/issues/{issue}/comments',
} satisfies RouteDefinition<["post"]>

/**
* @see \App\Http\Controllers\IssueController::store
 * @see app/Http/Controllers/IssueController.php:95
 * @route '/dashboard/projects/{project}/issues/{issue}/comments'
 */
store.url = (args: { project: string | { uuid: string }, issue: string | { uuid: string } } | [project: string | { uuid: string }, issue: string | { uuid: string } ], options?: RouteQueryOptions) => {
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

    return store.definition.url
            .replace('{project}', parsedArgs.project.toString())
            .replace('{issue}', parsedArgs.issue.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Http\Controllers\IssueController::store
 * @see app/Http/Controllers/IssueController.php:95
 * @route '/dashboard/projects/{project}/issues/{issue}/comments'
 */
store.post = (args: { project: string | { uuid: string }, issue: string | { uuid: string } } | [project: string | { uuid: string }, issue: string | { uuid: string } ], options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(args, options),
    method: 'post',
})

/**
* @see \App\Http\Controllers\IssueController::destroy
 * @see app/Http/Controllers/IssueController.php:111
 * @route '/dashboard/projects/{project}/issues/{issue}/comments/{comment}'
 */
export const destroy = (args: { project: string | { uuid: string }, issue: string | { uuid: string }, comment: string | { uuid: string } } | [project: string | { uuid: string }, issue: string | { uuid: string }, comment: string | { uuid: string } ], options?: RouteQueryOptions): RouteDefinition<'delete'> => ({
    url: destroy.url(args, options),
    method: 'delete',
})

destroy.definition = {
    methods: ["delete"],
    url: '/dashboard/projects/{project}/issues/{issue}/comments/{comment}',
} satisfies RouteDefinition<["delete"]>

/**
* @see \App\Http\Controllers\IssueController::destroy
 * @see app/Http/Controllers/IssueController.php:111
 * @route '/dashboard/projects/{project}/issues/{issue}/comments/{comment}'
 */
destroy.url = (args: { project: string | { uuid: string }, issue: string | { uuid: string }, comment: string | { uuid: string } } | [project: string | { uuid: string }, issue: string | { uuid: string }, comment: string | { uuid: string } ], options?: RouteQueryOptions) => {
    if (Array.isArray(args)) {
        args = {
                    project: args[0],
                    issue: args[1],
                    comment: args[2],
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
                                comment: typeof args.comment === 'object'
                ? args.comment.uuid
                : args.comment,
                }

    return destroy.definition.url
            .replace('{project}', parsedArgs.project.toString())
            .replace('{issue}', parsedArgs.issue.toString())
            .replace('{comment}', parsedArgs.comment.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Http\Controllers\IssueController::destroy
 * @see app/Http/Controllers/IssueController.php:111
 * @route '/dashboard/projects/{project}/issues/{issue}/comments/{comment}'
 */
destroy.delete = (args: { project: string | { uuid: string }, issue: string | { uuid: string }, comment: string | { uuid: string } } | [project: string | { uuid: string }, issue: string | { uuid: string }, comment: string | { uuid: string } ], options?: RouteQueryOptions): RouteDefinition<'delete'> => ({
    url: destroy.url(args, options),
    method: 'delete',
})
const comments = {
    store: Object.assign(store, store),
destroy: Object.assign(destroy, destroy),
}

export default comments