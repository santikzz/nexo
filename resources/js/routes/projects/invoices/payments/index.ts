import { queryParams, type RouteQueryOptions, type RouteDefinition, applyUrlDefaults } from './../../../../wayfinder'
/**
* @see \App\Http\Controllers\InvoiceController::store
 * @see app/Http/Controllers/InvoiceController.php:116
 * @route '/dashboard/projects/{project}/invoices/{invoice}/payments'
 */
export const store = (args: { project: string | { uuid: string }, invoice: string | { uuid: string } } | [project: string | { uuid: string }, invoice: string | { uuid: string } ], options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(args, options),
    method: 'post',
})

store.definition = {
    methods: ["post"],
    url: '/dashboard/projects/{project}/invoices/{invoice}/payments',
} satisfies RouteDefinition<["post"]>

/**
* @see \App\Http\Controllers\InvoiceController::store
 * @see app/Http/Controllers/InvoiceController.php:116
 * @route '/dashboard/projects/{project}/invoices/{invoice}/payments'
 */
store.url = (args: { project: string | { uuid: string }, invoice: string | { uuid: string } } | [project: string | { uuid: string }, invoice: string | { uuid: string } ], options?: RouteQueryOptions) => {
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

    return store.definition.url
            .replace('{project}', parsedArgs.project.toString())
            .replace('{invoice}', parsedArgs.invoice.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Http\Controllers\InvoiceController::store
 * @see app/Http/Controllers/InvoiceController.php:116
 * @route '/dashboard/projects/{project}/invoices/{invoice}/payments'
 */
store.post = (args: { project: string | { uuid: string }, invoice: string | { uuid: string } } | [project: string | { uuid: string }, invoice: string | { uuid: string } ], options?: RouteQueryOptions): RouteDefinition<'post'> => ({
    url: store.url(args, options),
    method: 'post',
})

/**
* @see \App\Http\Controllers\InvoiceController::destroy
 * @see app/Http/Controllers/InvoiceController.php:131
 * @route '/dashboard/projects/{project}/invoices/{invoice}/payments/{payment}'
 */
export const destroy = (args: { project: string | { uuid: string }, invoice: string | { uuid: string }, payment: number | { id: number } } | [project: string | { uuid: string }, invoice: string | { uuid: string }, payment: number | { id: number } ], options?: RouteQueryOptions): RouteDefinition<'delete'> => ({
    url: destroy.url(args, options),
    method: 'delete',
})

destroy.definition = {
    methods: ["delete"],
    url: '/dashboard/projects/{project}/invoices/{invoice}/payments/{payment}',
} satisfies RouteDefinition<["delete"]>

/**
* @see \App\Http\Controllers\InvoiceController::destroy
 * @see app/Http/Controllers/InvoiceController.php:131
 * @route '/dashboard/projects/{project}/invoices/{invoice}/payments/{payment}'
 */
destroy.url = (args: { project: string | { uuid: string }, invoice: string | { uuid: string }, payment: number | { id: number } } | [project: string | { uuid: string }, invoice: string | { uuid: string }, payment: number | { id: number } ], options?: RouteQueryOptions) => {
    if (Array.isArray(args)) {
        args = {
                    project: args[0],
                    invoice: args[1],
                    payment: args[2],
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
                                payment: typeof args.payment === 'object'
                ? args.payment.id
                : args.payment,
                }

    return destroy.definition.url
            .replace('{project}', parsedArgs.project.toString())
            .replace('{invoice}', parsedArgs.invoice.toString())
            .replace('{payment}', parsedArgs.payment.toString())
            .replace(/\/+$/, '') + queryParams(options)
}

/**
* @see \App\Http\Controllers\InvoiceController::destroy
 * @see app/Http/Controllers/InvoiceController.php:131
 * @route '/dashboard/projects/{project}/invoices/{invoice}/payments/{payment}'
 */
destroy.delete = (args: { project: string | { uuid: string }, invoice: string | { uuid: string }, payment: number | { id: number } } | [project: string | { uuid: string }, invoice: string | { uuid: string }, payment: number | { id: number } ], options?: RouteQueryOptions): RouteDefinition<'delete'> => ({
    url: destroy.url(args, options),
    method: 'delete',
})
const payments = {
    store: Object.assign(store, store),
destroy: Object.assign(destroy, destroy),
}

export default payments