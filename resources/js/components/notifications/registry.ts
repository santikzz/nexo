import { DefaultNotification } from './items/default-notification';
import { EventReminderNotification } from './items/event-reminder-notification';
import { FormSubmittedNotification } from './items/form-submitted-notification';
import { IssueCommentNotification } from './items/issue-comment-notification';
import { IssueNotification } from './items/issue-notification';
import { LinkedInExpiringNotification } from './items/linkedin-expiring-notification';
import { SocialPublicationNotification } from './items/social-publication-notification';
import { TaskNotification } from './items/task-notification';
import { NotificationProps } from './types';

// maps a notification's `component` slug (set by the php notification class) to the
// react component that renders it. add a new notification type = add one line here.
export const notificationRegistry: Record<string, React.FC<NotificationProps>> = {
    'issue-notification': IssueNotification,
    'issue-comment-notification': IssueCommentNotification,
    'event-reminder': EventReminderNotification,
    'task-notification': TaskNotification,
    'social-publication': SocialPublicationNotification,
    'linkedin-expiring': LinkedInExpiringNotification,
    'form-submitted': FormSubmittedNotification,
};

export function resolveNotificationComponent(slug: string): React.FC<NotificationProps> {
    return notificationRegistry[slug] ?? DefaultNotification;
}
