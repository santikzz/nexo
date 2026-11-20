import { queryParams, type RouteQueryOptions, type RouteDefinition, applyUrlDefaults } from './../../../../wayfinder'
/**
* @see \App\Http\Controllers\TaskController::index
 * @see app/Http/Controllers/TaskController.php:22
 * @route '/dashboard/projects/{project}/tasks'
 */
export const index = (args: { project: string | { uuid: string } } | [project: string | { uuid: string } ] | string | { uuid: string }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(args, options),
    method: 'get',
})

index.definition = {
    methods: ["get","head"],
    url: '/dashboard/projects/{project}/tasks',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Http\Controllers\TaskController::index
 * @see app/Http/Controllers/TaskController.php:22
 * @route '/dashboard/projects/{project}/tasks'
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
* @see \App\Http\Controllers\TaskController::index
 * @see app/Http/Controllers/TaskController.php:22
 * @route '/dashboard/projects/{project}/tasks'
 */
index.get = (args: { project: string | { uuid: string } } | [project: string | { uuid: string } ] | string | { uuid: string }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(args, options),
    method: 'get',
})
/**
* @see \App\Http\Controllers\TaskController::index
 * @see app/Http/Controllers/TaskController.php:22
 * @route '/dashboard/projects/{project}/tasks'
 */
index.head = (args: { project: string | { uuid: string } } | [project: string | { uuid: string } ] | string | { uuid: string }, options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: index.url(args, options),
    method: 'head',
})

/**
* @see \App\Http\Controllers\TaskController::reorder
 * @see app/Http/Controllers/TaskController.php:110
 * @route '/dashboard/projects/{project}/tasks/reorder'
 */
export const reorder = (args: { project: string | { uuid: string } } | [project: string | { uuid: string } ] | string | { uuid: string }, options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: reorder.url(args, options),
    method: 'post',
})

reorder.definition = {
    methods: ["post"],
    url: '/dashboard/projects/{project}/tasks/reorder',
} satisfies RouteDefinition<["post"]>

/**
* @see \App\Http\Controllers\TaskController::reorder
 * @see app/Http/Controllers/TaskController.php:110
 * @route '/dashboard/projects/{project}/tasks/reorder'
 */
reorder.url = (args: { project: string | { uuid: string } } | [project: string | { uuid: string } ] | string | { uuid: string }, options?: RouteQueryOptions) => {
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

    return reorder.definition.url
            .replace('{project}', parsedArgs.project.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Http\Controllers\TaskController::reorder
 * @see app/Http/Controllers/TaskController.php:110
 * @route '/dashboard/projects/{project}/tasks/reorder'
 */
reorder.post = (args: { project: string | { uuid: string } } | [project: string | { uuid: string } ] | string | { uuid: string }, options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: reorder.url(args, options),
    method: 'post',
})

/**
* @see \App\Http\Controllers\TaskController::store
 * @see app/Http/Controllers/TaskController.php:48
 * @route '/dashboard/projects/{project}/tasks'
 */
export const store = (args: { project: string | { uuid: string } } | [project: string | { uuid: string } ] | string | { uuid: string }, options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(args, options),
    method: 'post',
})

store.definition = {
    methods: ["post"],
    url: '/dashboard/projects/{project}/tasks',
} satisfies RouteDefinition<["post"]>

/**
* @see \App\Http\Controllers\TaskController::store
 * @see app/Http/Controllers/TaskController.php:48
 * @route '/dashboard/projects/{project}/tasks'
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
* @see \App\Http\Controllers\TaskController::store
 * @see app/Http/Controllers/TaskController.php:48
 * @route '/dashboard/projects/{project}/tasks'
 */
store.post = (args: { project: string | { uuid: string } } | [project: string | { uuid: string } ] | string | { uuid: string }, options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(args, options),
    method: 'post',
})

/**
* @see \App\Http\Controllers\TaskController::show
 * @see app/Http/Controllers/TaskController.php:65
 * @route '/dashboard/projects/{project}/tasks/{task}'
 */
export const show = (args: { project: string | { uuid: string }, task: string | { uuid: string } } | [project: string | { uuid: string }, task: string | { uuid: string } ], options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: show.url(args, options),
    method: 'get',
})

show.definition = {
    methods: ["get","head"],
    url: '/dashboard/projects/{project}/tasks/{task}',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Http\Controllers\TaskController::show
 * @see app/Http/Controllers/TaskController.php:65
 * @route '/dashboard/projects/{project}/tasks/{task}'
 */
show.url = (args: { project: string | { uuid: string }, task: string | { uuid: string } } | [project: string | { uuid: string }, task: string | { uuid: string } ], options?: RouteQueryOptions) => {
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

    return show.definition.url
            .replace('{project}', parsedArgs.project.toString())
            .replace('{task}', parsedArgs.task.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Http\Controllers\TaskController::show
 * @see app/Http/Controllers/TaskController.php:65
 * @route '/dashboard/projects/{project}/tasks/{task}'
 */
show.get = (args: { project: string | { uuid: string }, task: string | { uuid: string } } | [project: string | { uuid: string }, task: string | { uuid: string } ], options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: show.url(args, options),
    method: 'get',
})
/**
* @see \App\Http\Controllers\TaskController::show
 * @see app/Http/Controllers/TaskController.php:65
 * @route '/dashboard/projects/{project}/tasks/{task}'
 */
show.head = (args: { project: string | { uuid: string }, task: string | { uuid: string } } | [project: string | { uuid: string }, task: string | { uuid: string } ], options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: show.url(args, options),
    method: 'head',
})

/**
* @see \App\Http\Controllers\TaskController::update
 * @see app/Http/Controllers/TaskController.php:78
 * @route '/dashboard/projects/{project}/tasks/{task}'
 */
export const update = (args: { project: string | { uuid: string }, task: string | { uuid: string } } | [project: string | { uuid: string }, task: string | { uuid: string } ], options?: RouteQueryOptions): RouteDefinition<'put'> => ({
    url: update.url(args, options),
    method: 'put',
})

update.definition = {
    methods: ["put"],
    url: '/dashboard/projects/{project}/tasks/{task}',
} satisfies RouteDefinition<["put"]>

/**
* @see \App\Http\Controllers\TaskController::update
 * @see app/Http/Controllers/TaskController.php:78
 * @route '/dashboard/projects/{project}/tasks/{task}'
 */
update.url = (args: { project: string | { uuid: string }, task: string | { uuid: string } } | [project: string | { uuid: string }, task: string | { uuid: string } ], options?: RouteQueryOptions) => {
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

    return update.definition.url
            .replace('{project}', parsedArgs.project.toString())
            .replace('{task}', parsedArgs.task.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Http\Controllers\TaskController::update
 * @see app/Http/Controllers/TaskController.php:78
 * @route '/dashboard/projects/{project}/tasks/{task}'
 */
update.put = (args: { project: string | { uuid: string }, task: string | { uuid: string } } | [project: string | { uuid: string }, task: string | { uuid: string } ], options?: RouteQueryOptions): RouteDefinition<'put'> => ({
    url: update.url(args, options),
    method: 'put',
})

/**
* @see \App\Http\Controllers\TaskController::destroy
 * @see app/Http/Controllers/TaskController.php:97
 * @route '/dashboard/projects/{project}/tasks/{task}'
 */
export const destroy = (args: { project: string | { uuid: string }, task: string | { uuid: string } } | [project: string | { uuid: string }, task: string | { uuid: string } ], options?: RouteQueryOptions): RouteDefinition<'delete'> => ({
    url: destroy.url(args, options),
    method: 'delete',
})

destroy.definition = {
    methods: ["delete"],
    url: '/dashboard/projects/{project}/tasks/{task}',
} satisfies RouteDefinition<["delete"]>

/**
* @see \App\Http\Controllers\TaskController::destroy
 * @see app/Http/Controllers/TaskController.php:97
 * @route '/dashboard/projects/{project}/tasks/{task}'
 */
destroy.url = (args: { project: string | { uuid: string }, task: string | { uuid: string } } | [project: string | { uuid: string }, task: string | { uuid: string } ], options?: RouteQueryOptions) => {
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

    return destroy.definition.url
            .replace('{project}', parsedArgs.project.toString())
            .replace('{task}', parsedArgs.task.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Http\Controllers\TaskController::destroy
 * @see app/Http/Controllers/TaskController.php:97
 * @route '/dashboard/projects/{project}/tasks/{task}'
 */
destroy.delete = (args: { project: string | { uuid: string }, task: string | { uuid: string } } | [project: string | { uuid: string }, task: string | { uuid: string } ], options?: RouteQueryOptions): RouteDefinition<'delete'> => ({
    url: destroy.url(args, options),
    method: 'delete',
})

/**
* @see \App\Http\Controllers\TaskController::storeTime
 * @see app/Http/Controllers/TaskController.php:139
 * @route '/dashboard/projects/{project}/tasks/{task}/time'
 */
export const storeTime = (args: { project: string | { uuid: string }, task: string | { uuid: string } } | [project: string | { uuid: string }, task: string | { uuid: string } ], options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: storeTime.url(args, options),
    method: 'post',
})

storeTime.definition = {
    methods: ["post"],
    url: '/dashboard/projects/{project}/tasks/{task}/time',
} satisfies RouteDefinition<["post"]>

/**
* @see \App\Http\Controllers\TaskController::storeTime
 * @see app/Http/Controllers/TaskController.php:139
 * @route '/dashboard/projects/{project}/tasks/{task}/time'
 */
storeTime.url = (args: { project: string | { uuid: string }, task: string | { uuid: string } } | [project: string | { uuid: string }, task: string | { uuid: string } ], options?: RouteQueryOptions) => {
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

    return storeTime.definition.url
            .replace('{project}', parsedArgs.project.toString())
            .replace('{task}', parsedArgs.task.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Http\Controllers\TaskController::storeTime
 * @see app/Http/Controllers/TaskController.php:139
 * @route '/dashboard/projects/{project}/tasks/{task}/time'
 */
storeTime.post = (args: { project: string | { uuid: string }, task: string | { uuid: string } } | [project: string | { uuid: string }, task: string | { uuid: string } ], options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: storeTime.url(args, options),
    method: 'post',
})

/**
* @see \App\Http\Controllers\TaskController::destroyTime
 * @see app/Http/Controllers/TaskController.php:157
 * @route '/dashboard/projects/{project}/tasks/{task}/time/{timeEntry}'
 */
export const destroyTime = (args: { project: string | { uuid: string }, task: string | { uuid: string }, timeEntry: string | { uuid: string } } | [project: string | { uuid: string }, task: string | { uuid: string }, timeEntry: string | { uuid: string } ], options?: RouteQueryOptions): RouteDefinition<'delete'> => ({
    url: destroyTime.url(args, options),
    method: 'delete',
})

destroyTime.definition = {
    methods: ["delete"],
    url: '/dashboard/projects/{project}/tasks/{task}/time/{timeEntry}',
} satisfies RouteDefinition<["delete"]>

/**
* @see \App\Http\Controllers\TaskController::destroyTime
 * @see app/Http/Controllers/TaskController.php:157
 * @route '/dashboard/projects/{project}/tasks/{task}/time/{timeEntry}'
 */
destroyTime.url = (args: { project: string | { uuid: string }, task: string | { uuid: string }, timeEntry: string | { uuid: string } } | [project: string | { uuid: string }, task: string | { uuid: string }, timeEntry: string | { uuid: string } ], options?: RouteQueryOptions) => {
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

    return destroyTime.definition.url
            .replace('{project}', parsedArgs.project.toString())
            .replace('{task}', parsedArgs.task.toString())
            .replace('{timeEntry}', parsedArgs.timeEntry.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Http\Controllers\TaskController::destroyTime
 * @see app/Http/Controllers/TaskController.php:157
 * @route '/dashboard/projects/{project}/tasks/{task}/time/{timeEntry}'
 */
destroyTime.delete = (args: { project: string | { uuid: string }, task: string | { uuid: string }, timeEntry: string | { uuid: string } } | [project: string | { uuid: string }, task: string | { uuid: string }, timeEntry: string | { uuid: string } ], options?: RouteQueryOptions): RouteDefinition<'delete'> => ({
    url: destroyTime.url(args, options),
    method: 'delete',
})
const TaskController = { index, reorder, store, show, update, destroy, storeTime, destroyTime }

export default TaskController