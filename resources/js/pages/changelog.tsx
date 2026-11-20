import { AdminLayout } from "@/components/admin/admin-layout";
import { useEffect } from "react";

const CBadge = ({
    type,
    children,
    desc,
    small,
}: {
    type: 'fix' | 'feature' | 'improvement' | 'breaking' | 'security' | 'deprecated';
    children?: React.ReactNode
    desc?: String,
    small?: React.ReactNode,
}) => {
    const badgeStyles = {
        fix: "border-transparent bg-lozenge-resolved text-white",
        feature: "border-transparent bg-lozenge-review text-white",
        improvement: "border-transparent bg-lozenge-progress text-white",
        breaking: "border-transparent bg-destructive text-white",
        security: "border-warning bg-card text-warning-ink",
        deprecated: "border-border bg-muted text-muted-foreground"
    };

    const badgeLabels = {
        fix: "Fix",
        feature: "Feature",
        improvement: "Improvement",
        breaking: "Breaking",
        security: "Security",
        deprecated: "Deprecated"
    };

    return (
        <div className="flex gap-2 items-center">
            <span className={`inline-flex items-center border rounded px-2 py-0.5 text-xs font-medium ${badgeStyles[type]}`}>
                {badgeLabels[type]}
            </span>
            <p className="text-sm leading-relaxed">{children || desc}</p>
            {small && <span className="text-[0.70rem] text-black/50">{small}</span>}
        </div>
    );
};

const SemverExplanation = () => (
    <div className="rounded border p-4 bg-muted">
        <p className="text-xs text-muted-foreground">
            Semantic Versioning uses MAJOR.MINOR.PATCH (e.g., 1.2.5)
            <br />
            1 MAJOR → breaking changes.
            <br />
            2 MINOR → new features, improvements.
            <br />
            5 PATCH → bug fixes.
        </p>
    </div>
);

/* ==================================================================================================================== */
export const CURRENT_CHANGELOG_VERSION = "1.20.0";   // <========================= !!!! DON'T FORGET TO UPDATE THIS !!!!
/* ==================================================================================================================== */

export default function ChangelogPage() {

    const breadcrumbs = [
        { title: 'Changelog', href: '/dashboard/changelog' },
    ];

    useEffect(() => {
        localStorage.setItem('lastSeenChangelogVersion', CURRENT_CHANGELOG_VERSION);
    }, []);

    return (
        <AdminLayout
            title='Changelog'
            breadcrumbs={breadcrumbs}
        >

            <div className="space-y-6">
                <div>
                    <h1 className="text-3xl font-bold tracking-tight">
                        Changelog
                    </h1>
                    <p className="text-muted-foreground">
                        Latest updates and improvements to the platform.
                    </p>
                </div>

                <SemverExplanation />

                <div className="space-y-8">

                    {/* Version 1.10.0 */}
                    <div className="border rounded-lg p-6 bg-card">
                        <div className="flex items-center justify-between mb-4">
                            <h2 className="text-2xl font-semibold">Version 1.10.0</h2>
                            <span className="text-sm text-muted-foreground">June 22nd, 2026</span>
                        </div>
                        <div className="flex flex-col gap-2">
                            <CBadge type="feature" desc="New Recurring tab on the tasks page listing every recurring task, with a counter of the occurrences each has spawned" />
                            <CBadge type="feature" desc="Open a recurring task to see all of its spawned occurrences, then stop the recurrence or delete the task along with every occurrence" />
                            <CBadge type="feature" desc="Select tasks with checkboxes in the tasks and recurring tables to delete or archive several at once" />
                        </div>
                    </div>

                    {/* Version 1.9.0 */}
                    <div className="border rounded-lg p-6 bg-card">
                        <div className="flex items-center justify-between mb-4">
                            <h2 className="text-2xl font-semibold">Version 1.9.0</h2>
                            <span className="text-sm text-muted-foreground">June 11th, 2026</span>
                        </div>
                        <div className="flex flex-col gap-2">
                            <CBadge type="feature" desc="Calendar: create events and reminders with month, week, day and agenda views" />
                            <CBadge type="feature" desc="Per-user Google Calendar sync: connect your Google account to sync events both ways automatically" />
                            <CBadge type="feature" desc="Recurring events (daily, weekdays, weekly, monthly, yearly) with the option to delete a single occurrence" />
                            <CBadge type="feature" desc="In-app event reminders delivered as notifications, plus Google's own reminders on synced events" />
                            <CBadge type="improvement" desc="Quick date navigation: jump to any day from a calendar dropdown with month and year selectors" />
                            <CBadge type="improvement" desc="Manual sync now refreshes the calendar in place, no page reload needed" />
                            <CBadge type="improvement" desc="Cleaner event chips and blocks that match the app's style, with disconnect tucked into an actions menu" />
                            <CBadge type="fix" desc="Fix all-day events showing on the wrong day in negative-offset timezones" />
                        </div>
                    </div>

                    {/* Version 1.8.0 */}
                    <div className="border rounded-lg p-6 bg-card">
                        <div className="flex items-center justify-between mb-4">
                            <h2 className="text-2xl font-semibold">Version 1.8.0</h2>
                            <span className="text-sm text-muted-foreground">June 11th, 2026</span>
                        </div>
                        <div className="flex flex-col gap-2">
                            <CBadge type="feature" desc="New issue notifications: project members are notified when someone reports an issue, with reporter, project, title and description" />
                            <CBadge type="feature" desc="Discord webhook integration: post app events to a Discord channel, with per-event toggles in Settings > Notifications" />
                            <CBadge type="improvement" desc="Redesigned notifications dropdown: mark single or all as read, delete notifications, and a cleaner unread badge" />
                            <CBadge type="improvement" desc="Notifications page now supports mark as read, delete and pagination" />
                            <CBadge type="feature" desc="Context toggle on prompts: mark a prompt as context to make it available for injection in the playground" />
                            <CBadge type="improvement" desc="Prompt create and edit now open in a dialog instead of a separate page" />
                            <CBadge type="improvement" desc="Prompt tags are searchable with suggestions from your existing prompts" />
                            <CBadge type="improvement" desc="Dashboard tasks table is now sortable by any column, with your sort preference remembered" />
                            <CBadge type="feature" desc="Recurring tasks: a task can automatically create a copy of itself every N days, weeks or months, or on a fixed day of the month, forever or a set number of times" />
                            <CBadge type="improvement" desc="Redesigned task create/edit dialog with cleaner inputs, icons and clearer validation" />
                        </div>
                    </div>

                    {/* Version 1.7.1 */}
                    <div className="border rounded-lg p-6 bg-card">
                        <div className="flex items-center justify-between mb-4">
                            <h2 className="text-2xl font-semibold">Version 1.7.1</h2>
                            <span className="text-sm text-muted-foreground">June 10th, 2026</span>
                        </div>
                        <div className="flex flex-col gap-2">
                            <CBadge type="fix" desc="Fix google auth not persistent" />
                        </div>
                    </div>

                    {/* Version 1.7.0 */}
                    <div className="border rounded-lg p-6 bg-card">
                        <div className="flex items-center justify-between mb-4">
                            <h2 className="text-2xl font-semibold">Version 1.7.0</h2>
                            <span className="text-sm text-muted-foreground">June 10th, 2026</span>
                        </div>
                        <div className="flex flex-col gap-2">
                            <CBadge type="feature" desc="Notifications system with a bell in the header and a dedicated notifications page" />
                            <CBadge type="feature" desc="Real-time notifications delivered instantly over websockets, no refresh needed" />
                            <CBadge type="feature" desc="Unread badge and mark-all-as-read from the notifications dropdown" />
                            <CBadge type="improvement" desc="Modular notification types: each kind renders its own component, easy to extend" />
                        </div>
                    </div>

                    {/* Version 1.6.0 */}
                    <div className="border rounded-lg p-6 bg-card">
                        <div className="flex items-center justify-between mb-4">
                            <h2 className="text-2xl font-semibold">Version 1.6.0</h2>
                            <span className="text-sm text-muted-foreground">June 10th, 2026</span>
                        </div>
                        <div className="flex flex-col gap-2">
                            <CBadge type="feature" desc="Stop the task timer directly from the task detail dialog, not only the header" />
                            <CBadge type="feature" desc="Discard timer option on the stop confirmation to clear the running timer without logging any time" />
                            <CBadge type="feature" desc="Optional description field on prompts for notes and reference links, shown under the title in the playground" />
                            <CBadge type="improvement" desc="Task create dialog now defaults assignee to the current user" />
                        </div>
                    </div>

                    {/* Version 1.5.0 */}
                    <div className="border rounded-lg p-6 bg-card">
                        <div className="flex items-center justify-between mb-4">
                            <h2 className="text-2xl font-semibold">Version 1.5.0</h2>
                            <span className="text-sm text-muted-foreground">June 10th, 2026</span>
                        </div>
                        <div className="flex flex-col gap-2">
                            <CBadge type="feature" desc="Folders and subfolders to organize documents, in projects and your personal space" />
                            <CBadge type="feature" desc="Drive-style documents browser: folders and files in one list, with switchable table and grid views" />
                            <CBadge type="feature" desc="Full content search: finds text inside documents and uploaded files (PDF, Word, text), with highlighted matches" />
                            <CBadge type="feature" desc="Trash for documents and folders, with restore and automatic cleanup after 7 days" />
                            <CBadge type="feature" desc="Rename, duplicate and move documents from a per-item actions menu" />
                            <CBadge type="feature" desc="Per-member access overrides on project documents (hide, read or write for specific people)" />
                            <CBadge type="improvement" desc="Sort documents by name, owner, location or last modified; alphabetical by default" />
                            <CBadge type="improvement" desc="File type icons to tell folders, documents and uploads apart at a glance" />
                            <CBadge type="improvement" desc="Cleaner documents toolbar with breadcrumbs, search results count and empty states" />
                            <CBadge type="improvement" desc="Document editor page widened to standard page size for a better writing area" />
                            <CBadge type="feature" desc="Syntax highlighting in code blocks, with a language selector" />
                        </div>
                    </div>

                    {/* Version 1.4.0 */}
                    <div className="border rounded-lg p-6 bg-card">
                        <div className="flex items-center justify-between mb-4">
                            <h2 className="text-2xl font-semibold">Version 1.4.0</h2>
                            <span className="text-sm text-muted-foreground">June 8th, 2026</span>
                        </div>
                        <div className="flex flex-col gap-2">
                            <CBadge type="feature" desc="Added the vault to store sensitive information like API keys, credentials, etc." />
                            <CBadge type="feature" desc="Help / Wiki page explaining each feature, linked from the user menu" />
                            <CBadge type="improvement" desc="Dashboard pending tasks table now shows all pending tasks with estimated and worked hours" />
                            <CBadge type="feature" desc="New dashboard card with the total estimated time of pending tasks" />
                            <CBadge type="feature" desc="Changelog link in the sidebar footer" />
                            <CBadge type="feature" desc="Sidebar count badges for pending tasks and open issues" />
                            <CBadge type="feature" desc="Archive projects to hide them from your sidebar, with a per-user 'show archived' toggle" />
                            <CBadge type="fix" desc="Cards can now be dropped into empty kanban columns" />
                        </div>
                    </div>

                    {/* Version 1.3.0 */}
                    <div className="border rounded-lg p-6 bg-card">
                        <div className="flex items-center justify-between mb-4">
                            <h2 className="text-2xl font-semibold">Version 1.3.0</h2>
                            <span className="text-sm text-muted-foreground">June 7th, 2026</span>
                        </div>
                        <div className="flex flex-col gap-2">
                            <CBadge type="feature" desc="Documents system with role-based access control, public sharing and upload improvements" />
                            <CBadge type="feature" desc="Prompt templates system" />
                            <CBadge type="feature" desc="Private documents served through signed URLs" />
                            <CBadge type="feature" desc="Quick-add task button on kanban columns" />
                            <CBadge type="improvement" desc="Refined documents UI and behavior" />
                            <CBadge type="improvement" desc="Drag handle for projects in the sidebar" />
                            <CBadge type="fix" desc="Updated project issue icon" />
                        </div>
                    </div>

                    {/* Version 1.2.0 */}
                    <div className="border rounded-lg p-6 bg-card">
                        <div className="flex items-center justify-between mb-4">
                            <h2 className="text-2xl font-semibold">Version 1.2.0</h2>
                            <span className="text-sm text-muted-foreground">June 5th, 2026</span>
                        </div>
                        <div className="flex flex-col gap-2">
                            <CBadge type="feature" desc="Issues / tickets system" />
                            <CBadge type="feature" desc="Public homepage" />
                            <CBadge type="feature" desc="Global task timer" />
                            <CBadge type="feature" desc="Global invoicing" />
                            <CBadge type="feature" desc="CLI command to create users" />
                            <CBadge type="feature" desc="Quick project creation, project logo and color, per-user project ordering" />
                            <CBadge type="feature" desc="Pending account approval on register, with auth animation" />
                            <CBadge type="improvement" desc="Kanban titles and page prefetching" />
                            <CBadge type="improvement" desc="General UI and style refinements" />
                            <CBadge type="fix" desc="Page title and favicon fix" />
                        </div>
                    </div>

                    {/* Version 1.1.0 */}
                    <div className="border rounded-lg p-6 bg-card">
                        <div className="flex items-center justify-between mb-4">
                            <h2 className="text-2xl font-semibold">Version 1.1.0</h2>
                            <span className="text-sm text-muted-foreground">June 4th, 2026</span>
                        </div>
                        <div className="flex flex-col gap-2">
                            <CBadge type="feature" desc="Timesheet snapshots" />
                            <CBadge type="feature" desc="Auto-archive tasks and archived tasks filter" />
                            <CBadge type="improvement" desc="Improved time tracking, task form and detail, and seeders" />
                        </div>
                    </div>

                    {/* Version 1.0.0 */}
                    <div className="border rounded-lg p-6 bg-card">
                        <div className="flex items-center justify-between mb-4">
                            <h2 className="text-2xl font-semibold">Version 1.0.0</h2>
                            <span className="text-sm text-muted-foreground">June 3rd, 2026</span>
                        </div>
                        <div className="flex flex-col gap-2">
                            <CBadge type="feature" desc="Initial release" />
                            <CBadge type="feature" desc="Users and projects scaffold" />
                            <CBadge type="feature" desc="Tasks, tags and kanban board with full CRUD" />
                            <CBadge type="feature" desc="Task WYSIWYG editor and preview" />
                            <CBadge type="feature" desc="Invoicing" />
                            <CBadge type="feature" desc="Settings layout" />
                            <CBadge type="improvement" desc="Updated docker-compose" />
                        </div>
                    </div>

                </div>
            </div>

        </AdminLayout>
    )

}
