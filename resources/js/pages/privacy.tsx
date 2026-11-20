import { Head } from '@inertiajs/react';

export default function Privacy({ contact }: { contact: string }) {
    return (
        <>
            <Head title="Privacy Policy" />
            <div className="min-h-screen bg-background text-foreground">
                <div className="mx-auto max-w-3xl px-6 py-16">
                    <h1 className="mb-2 text-3xl font-semibold">Privacy Policy</h1>
                    <p className="mb-10 text-sm text-muted-foreground">Last updated: June 11, 2026</p>

                    <section className="mb-8">
                        <h2 className="mb-3 text-xl font-medium">1. Introduction</h2>
                        <p className="text-sm leading-relaxed text-muted-foreground">
                            This Privacy Policy describes how we collect, use, and protect your personal information
                            when you use our application, including features that integrate with third-party services
                            such as Google Calendar.
                        </p>
                    </section>

                    <section className="mb-8">
                        <h2 className="mb-3 text-xl font-medium">2. Information We Collect</h2>
                        <p className="mb-3 text-sm leading-relaxed text-muted-foreground">
                            We collect information you provide directly, including:
                        </p>
                        <ul className="list-disc pl-5 text-sm leading-relaxed text-muted-foreground space-y-1">
                            <li>Account information (name, email address, password)</li>
                            <li>Calendar events and scheduling data you create within the application</li>
                            <li>Google Calendar data when you authorize the integration (event titles, times, descriptions, attendees)</li>
                            <li>Usage data and activity logs</li>
                        </ul>
                    </section>

                    <section className="mb-8">
                        <h2 className="mb-3 text-xl font-medium">3. Google Calendar Integration</h2>
                        <p className="mb-3 text-sm leading-relaxed text-muted-foreground">
                            When you connect your Google Calendar account, we access your calendar data solely to
                            provide the sync functionality you requested. Specifically:
                        </p>
                        <ul className="list-disc pl-5 text-sm leading-relaxed text-muted-foreground space-y-1">
                            <li>We read and write calendar events on your behalf using OAuth 2.0 authorization</li>
                            <li>We store OAuth tokens securely to maintain the connection</li>
                            <li>We never sell or share your Google Calendar data with third parties</li>
                            <li>You can revoke access at any time from your account settings or from your Google account permissions</li>
                        </ul>
                        <p className="mt-3 text-sm leading-relaxed text-muted-foreground">
                            Our use of Google Calendar API data is limited to providing the calendar sync feature
                            and complies with the{' '}
                            <a
                                href="https://developers.google.com/terms/api-services-user-data-policy"
                                target="_blank"
                                rel="noopener noreferrer"
                                className="underline underline-offset-2"
                            >
                                Google API Services User Data Policy
                            </a>
                            , including the Limited Use requirements.
                        </p>
                    </section>

                    <section className="mb-8">
                        <h2 className="mb-3 text-xl font-medium">4. How We Use Your Information</h2>
                        <ul className="list-disc pl-5 text-sm leading-relaxed text-muted-foreground space-y-1">
                            <li>To provide, operate, and improve our services</li>
                            <li>To sync your calendar events with Google Calendar when authorized</li>
                            <li>To send notifications and reminders you have configured</li>
                            <li>To authenticate and secure your account</li>
                        </ul>
                    </section>

                    <section className="mb-8">
                        <h2 className="mb-3 text-xl font-medium">5. Data Retention</h2>
                        <p className="text-sm leading-relaxed text-muted-foreground">
                            We retain your data for as long as your account is active. You may request deletion of
                            your account and associated data at any time by contacting us. Google OAuth tokens are
                            deleted immediately when you disconnect your Google Calendar from our application.
                        </p>
                    </section>

                    <section className="mb-8">
                        <h2 className="mb-3 text-xl font-medium">6. Data Security</h2>
                        <p className="text-sm leading-relaxed text-muted-foreground">
                            We use industry-standard security measures to protect your data, including encryption
                            at rest and in transit, and access controls. OAuth tokens are stored encrypted and
                            are never exposed in plaintext outside our backend.
                        </p>
                    </section>

                    <section className="mb-8">
                        <h2 className="mb-3 text-xl font-medium">7. Third-Party Services</h2>
                        <p className="text-sm leading-relaxed text-muted-foreground">
                            We integrate with Google APIs. When you use the Google Calendar integration, your data
                            is also subject to{' '}
                            <a
                                href="https://policies.google.com/privacy"
                                target="_blank"
                                rel="noopener noreferrer"
                                className="underline underline-offset-2"
                            >
                                Google's Privacy Policy
                            </a>
                            .
                        </p>
                    </section>

                    <section className="mb-8">
                        <h2 className="mb-3 text-xl font-medium">8. Contact</h2>
                        <p className="text-sm leading-relaxed text-muted-foreground">
                            If you have questions about this Privacy Policy or how we handle your data, contact us at{' '}
                            <a href={`mailto:${contact}`} className="underline underline-offset-2">
                                {contact}
                            </a>
                        </p>
                    </section>
                </div>
            </div>
        </>
    );
}
