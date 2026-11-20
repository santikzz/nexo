import { queryParams, type RouteQueryOptions, type RouteDefinition, applyUrlDefaults } from './../../../../wayfinder'
/**
* @see \App\Http\Controllers\TaskController::store
 * @see app/Http/Controllers/TaskController.php:139
 * @route '/dashboard/projects/{project}/tasks/{task}/time'
 */
export const store = (args: { project: string | { uuid: string }, task: string | { uuid: string } } | [project: string | { uuid: string }, task: string | { uuid: string } ], options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(args, options),
    method: 'post',
})

store.definition = {
    methods: ["post"],
    url: '/dashboard/projects/{project}/tasks/{task}/time',
} satisfies RouteDefinition<["post"]>

/**
* @see \App\Http\Controllers\TaskController::store
 * @see app/Http/Controllers/TaskController.php:139
 * @route '/dashboard/projects/{project}/tasks/{task}/time'
 */
store.url = (args: { project: string | { uuid: string }, task: string | { uuid: string } } | [project: string | { uuid: string }, task: string | { uuid: string } ], options?: RouteQueryOptions) => {
    if (Array.isArray(args)) {
        args = {
                    project: args[0],
                    task: args[1],
                }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
                        project: typeof args.project === 'object'
                ? args.project.uuid
                : args.project,
                                task: typeof args.task === 'object'
                ? args.task.uuid
                : args.task,
                }

    return store.definition.url
            .replace('{project}', parsedArgs.project.toString())
            .replace('{task}', parsedArgs.task.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Http\Controllers\TaskController::store
 * @see app/Http/Controllers/TaskController.php:139
 * @route '/dashboard/projects/{project}/tasks/{task}/time'
 */
store.post = (args: { project: string | { uuid: string }, task: string | { uuid: string } } | [project: string | { uuid: string }, task: string | { uuid: string } ], options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(args, options),
    method: 'post',
})

/**
* @see \App\Http\Controllers\TaskController::destroy
 * @see app/Http/Controllers/TaskController.php:157
 * @route '/dashboard/projects/{project}/tasks/{task}/time/{timeEntry}'
 */
export const destroy = (args: { project: string | { uuid: string }, task: string | { uuid: string }, timeEntry: string | { uuid: string } } | [project: string | { uuid: string }, task: string | { uuid: string }, timeEntry: string | { uuid: string } ], options?: RouteQueryOptions): RouteDefinition<'delete'> => ({
    url: destroy.url(args, options),
    method: 'delete',
})

destroy.definition = {
    methods: ["delete"],
    url: '/dashboard/projects/{project}/tasks/{task}/time/{timeEntry}',
} satisfies RouteDefinition<["delete"]>

/**
* @see \App\Http\Controllers\TaskController::destroy
 * @see app/Http/Controllers/TaskController.php:157
 * @route '/dashboard/projects/{project}/tasks/{task}/time/{timeEntry}'
 */
destroy.url = (args: { project: string | { uuid: string }, task: string | { uuid: string }, timeEntry: string | { uuid: string } } | [project: string | { uuid: string }, task: string | { uuid: string }, timeEntry: string | { uuid: string } ], options?: RouteQueryOptions) => {
    if (Array.isArray(args)) {
        args = {
                    project: args[0],
                    task: args[1],
                    timeEntry: args[2],
                }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
                        project: typeof args.project === 'object'
                ? args.project.uuid
                : args.project,
                                task: typeof args.task === 'object'
                ? args.task.uuid
                : args.task,
                                timeEntry: typeof args.timeEntry === 'object'
                ? args.timeEntry.uuid
                : args.timeEntry,
                }

    return destroy.definition.url
            .replace('{project}', parsedArgs.project.toString())
            .replace('{task}', parsedArgs.task.toString())
            .replace('{timeEntry}', parsedArgs.timeEntry.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Http\Controllers\TaskController::destroy
 * @see app/Http/Controllers/TaskController.php:157
 * @route '/dashboard/projects/{project}/tasks/{task}/time/{timeEntry}'
 */
destroy.delete = (args: { project: string | { uuid: string }, task: string | { uuid: string }, timeEntry: string | { uuid: string } } | [project: string | { uuid: string }, task: string | { uuid: string }, timeEntry: string | { uuid: string } ], options?: RouteQueryOptions): RouteDefinition<'delete'> => ({
    url: destroy.url(args, options),
    method: 'delete',
})
const time = {
    store: Object.assign(store, store),
destroy: Object.assign(destroy, destroy),
}

export default time