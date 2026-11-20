import { queryParams, type RouteQueryOptions, type RouteDefinition, applyUrlDefaults } from './../../../wayfinder'
import payments from './payments'
/**
* @see \App\Http\Controllers\InvoiceController::index
 * @see app/Http/Controllers/InvoiceController.php:25
 * @route '/dashboard/projects/{project}/invoices'
 */
export const index = (args: { project: string | { uuid: string } } | [project: string | { uuid: string } ] | string | { uuid: string }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(args, options),
    method: 'get',
})

index.definition = {
    methods: ["get","head"],
    url: '/dashboard/projects/{project}/invoices',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Http\Controllers\InvoiceController::index
 * @see app/Http/Controllers/InvoiceController.php:25
 * @route '/dashboard/projects/{project}/invoices'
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
* @see \App\Http\Controllers\InvoiceController::index
 * @see app/Http/Controllers/InvoiceController.php:25
 * @route '/dashboard/projects/{project}/invoices'
 */
index.get = (args: { project: string | { uuid: string } } | [project: string | { uuid: string } ] | string | { uuid: string }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: index.url(args, options),
    method: 'get',
})
/**
* @see \App\Http\Controllers\InvoiceController::index
 * @see app/Http/Controllers/InvoiceController.php:25
 * @route '/dashboard/projects/{project}/invoices'
 */
index.head = (args: { project: string | { uuid: string } } | [project: string | { uuid: string } ] | string | { uuid: string }, options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: index.url(args, options),
    method: 'head',
})

/**
* @see \App\Http\Controllers\InvoiceController::summary
 * @see app/Http/Controllers/InvoiceController.php:50
 * @route '/dashboard/projects/{project}/invoices/summary'
 */
export const summary = (args: { project: string | { uuid: string } } | [project: string | { uuid: string } ] | string | { uuid: string }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: summary.url(args, options),
    method: 'get',
})

summary.definition = {
    methods: ["get","head"],
    url: '/dashboard/projects/{project}/invoices/summary',
} satisfies RouteDefinition<["get","head"]>

/**
* @see \App\Http\Controllers\InvoiceController::summary
 * @see app/Http/Controllers/InvoiceController.php:50
 * @route '/dashboard/projects/{project}/invoices/summary'
 */
summary.url = (args: { project: string | { uuid: string } } | [project: string | { uuid: string } ] | string | { uuid: string }, options?: RouteQueryOptions) => {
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

    return summary.definition.url
            .replace('{project}', parsedArgs.project.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Http\Controllers\InvoiceController::summary
 * @see app/Http/Controllers/InvoiceController.php:50
 * @route '/dashboard/projects/{project}/invoices/summary'
 */
summary.get = (args: { project: string | { uuid: string } } | [project: string | { uuid: string } ] | string | { uuid: string }, options?: RouteQueryOptions): RouteDefinition<'get'> => ({
    url: summary.url(args, options),
    method: 'get',
})
/**
* @see \App\Http\Controllers\InvoiceController::summary
 * @see app/Http/Controllers/InvoiceController.php:50
 * @route '/dashboard/projects/{project}/invoices/summary'
 */
summary.head = (args: { project: string | { uuid: string } } | [project: string | { uuid: string } ] | string | { uuid: string }, options?: RouteQueryOptions): RouteDefinition<'head'> => ({
    url: summary.url(args, options),
    method: 'head',
})

/**
* @see \App\Http\Controllers\InvoiceController::store
 * @see app/Http/Controllers/InvoiceController.php:64
 * @route '/dashboard/projects/{project}/invoices'
 */
export const store = (args: { project: string | { uuid: string } } | [project: string | { uuid: string } ] | string | { uuid: string }, options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(args, options),
    method: 'post',
})

store.definition = {
    methods: ["post"],
    url: '/dashboard/projects/{project}/invoices',
} satisfies RouteDefinition<["post"]>

/**
* @see \App\Http\Controllers\InvoiceController::store
 * @see app/Http/Controllers/InvoiceController.php:64
 * @route '/dashboard/projects/{project}/invoices'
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
* @see \App\Http\Controllers\InvoiceController::store
 * @see app/Http/Controllers/InvoiceController.php:64
 * @route '/dashboard/projects/{project}/invoices'
 */
store.post = (args: { project: string | { uuid: string } } | [project: string | { uuid: string } ] | string | { uuid: string }, options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(args, options),
    method: 'post',
})

/**
* @see \App\Http\Controllers\InvoiceController::update
 * @see app/Http/Controllers/InvoiceController.php:85
 * @route '/dashboard/projects/{project}/invoices/{invoice}'
 */
export const update = (args: { project: string | { uuid: string }, invoice: string | { uuid: string } } | [project: string | { uuid: string }, invoice: string | { uuid: string } ], options?: RouteQueryOptions): RouteDefinition<'put'> => ({
    url: update.url(args, options),
    method: 'put',
})

update.definition = {
    methods: ["put"],
    url: '/dashboard/projects/{project}/invoices/{invoice}',
} satisfies RouteDefinition<["put"]>

/**
* @see \App\Http\Controllers\InvoiceController::update
 * @see app/Http/Controllers/InvoiceController.php:85
 * @route '/dashboard/projects/{project}/invoices/{invoice}'
 */
update.url = (args: { project: string | { uuid: string }, invoice: string | { uuid: string } } | [project: string | { uuid: string }, invoice: string | { uuid: string } ], options?: RouteQueryOptions) => {
    if (Array.isArray(args)) {
        args = {
                    project: args[0],
                    invoice: args[1],
                }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
                        project: typeof args.project === 'object'
                ? args.project.uuid
                : args.project,
                                invoice: typeof args.invoice === 'object'
                ? args.invoice.uuid
                : args.invoice,
                }

    return update.definition.url
            .replace('{project}', parsedArgs.project.toString())
            .replace('{invoice}', parsedArgs.invoice.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Http\Controllers\InvoiceController::update
 * @see app/Http/Controllers/InvoiceController.php:85
 * @route '/dashboard/projects/{project}/invoices/{invoice}'
 */
update.put = (args: { project: string | { uuid: string }, invoice: string | { uuid: string } } | [project: string | { uuid: string }, invoice: string | { uuid: string } ], options?: RouteQueryOptions): RouteDefinition<'put'> => ({
    url: update.url(args, options),
    method: 'put',
})

/**
* @see \App\Http\Controllers\InvoiceController::destroy
 * @see app/Http/Controllers/InvoiceController.php:107
 * @route '/dashboard/projects/{project}/invoices/{invoice}'
 */
export const destroy = (args: { project: string | { uuid: string }, invoice: string | { uuid: string } } | [project: string | { uuid: string }, invoice: string | { uuid: string } ], options?: RouteQueryOptions): RouteDefinition<'delete'> => ({
    url: destroy.url(args, options),
    method: 'delete',
})

destroy.definition = {
    methods: ["delete"],
    url: '/dashboard/projects/{project}/invoices/{invoice}',
} satisfies RouteDefinition<["delete"]>

/**
* @see \App\Http\Controllers\InvoiceController::destroy
 * @see app/Http/Controllers/InvoiceController.php:107
 * @route '/dashboard/projects/{project}/invoices/{invoice}'
 */
destroy.url = (args: { project: string | { uuid: string }, invoice: string | { uuid: string } } | [project: string | { uuid: string }, invoice: string | { uuid: string } ], options?: RouteQueryOptions) => {
    if (Array.isArray(args)) {
        args = {
                    project: args[0],
                    invoice: args[1],
                }
    }

    args = applyUrlDefaults(args)

    const parsedArgs = {
                        project: typeof args.project === 'object'
                ? args.project.uuid
                : args.project,
                                invoice: typeof args.invoice === 'object'
                ? args.invoice.uuid
                : args.invoice,
                }

    return destroy.definition.url
            .replace('{project}', parsedArgs.project.toString())
            .replace('{invoice}', parsedArgs.invoice.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Http\Controllers\InvoiceController::destroy
 * @see app/Http/Controllers/InvoiceController.php:107
 * @route '/dashboard/projects/{project}/invoices/{invoice}'
 */
destroy.delete = (args: { project: string | { uuid: string }, invoice: string | { uuid: string } } | [project: string | { uuid: string }, invoice: string | { uuid: string } ], options?: RouteQueryOptions): RouteDefinition<'delete'> => ({
    url: destroy.url(args, options),
    method: 'delete',
})
const invoices = {
    index: Object.assign(index, index),
summary: Object.assign(summary, summary),
store: Object.assign(store, store),
update: Object.assign(update, update),
destroy: Object.assign(destroy, destroy),
payments: Object.assign(payments, payments),
}

export default invoices