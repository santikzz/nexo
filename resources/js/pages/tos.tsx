import { Head } from '@inertiajs/react';

export default function Tos({ contact }: { contact: string }) {
    return (
        <>
            <Head title="Terms of Service" />
            <div className="min-h-screen bg-background text-foreground">
                <div className="mx-auto max-w-3xl px-6 py-16">
                    <h1 className="mb-2 text-3xl font-semibold">Terms of Service</h1>
                    <p className="mb-10 text-sm text-muted-foreground">Last updated: June 11, 2026</p>

                    <section className="mb-8">
                        <h2 className="mb-3 text-xl font-medium">1. Acceptance of Terms</h2>
                        <p className="text-sm leading-relaxed text-muted-foreground">
                            By accessing or using this application, you agree to be bound by these Terms of Service.
                            If you do not agree to these terms, do not use the application.
                        </p>
                    </section>

                    <section className="mb-8">
                        <h2 className="mb-3 text-xl font-medium">2. Description of Service</h2>
                        <p className="text-sm leading-relaxed text-muted-foreground">
                            We provide a productivity and calendar management application that allows users to create,
                            manage, and synchronize calendar events, including optional integration with Google Calendar.
                        </p>
                    </section>

                    <section className="mb-8">
                        <h2 className="mb-3 text-xl font-medium">3. User Accounts</h2>
                        <ul className="list-disc pl-5 text-sm leading-relaxed text-muted-foreground space-y-1">
                            <li>You must provide accurate and complete information when creating an account</li>
                            <li>You are responsible for maintaining the security of your account credentials</li>
                            <li>You must not share your account with others or allow unauthorized access</li>
                            <li>You must notify us immediately of any unauthorized use of your account</li>
                        </ul>
                    </section>

                    <section className="mb-8">
                        <h2 className="mb-3 text-xl font-medium">4. Google Calendar Integration</h2>
                        <p className="mb-3 text-sm leading-relaxed text-muted-foreground">
                            When you connect your Google Calendar account:
                        </p>
                        <ul className="list-disc pl-5 text-sm leading-relaxed text-muted-foreground space-y-1">
                            <li>You authorize us to read and write calendar events on your behalf</li>
                            <li>You remain responsible for the content of events synced between our service and Google Calendar</li>
                            <li>You may disconnect the integration at any time from your account settings</li>
                            <li>Disconnecting will stop future syncing but will not retroactively delete events already synced to Google Calendar</li>
                        </ul>
                    </section>

                    <section className="mb-8">
                        <h2 className="mb-3 text-xl font-medium">5. Acceptable Use</h2>
                        <p className="mb-3 text-sm leading-relaxed text-muted-foreground">
                            You agree not to:
                        </p>
                        <ul className="list-disc pl-5 text-sm leading-relaxed text-muted-foreground space-y-1">
                            <li>Use the service for any unlawful purpose</li>
                            <li>Attempt to gain unauthorized access to the service or other users' data</li>
                            <li>Interfere with or disrupt the service or its infrastructure</li>
                            <li>Transmit malicious code or harmful content through the service</li>
                            <li>Use the service to send unsolicited communications</li>
                        </ul>
                    </section>

                    <section className="mb-8">
                        <h2 className="mb-3 text-xl font-medium">6. Intellectual Property</h2>
                        <p className="text-sm leading-relaxed text-muted-foreground">
                            The application and its original content, features, and functionality are owned by us and
                            are protected by applicable intellectual property laws. You retain ownership of any content
                            you create using the service.
                        </p>
                    </section>

                    <section className="mb-8">
                        <h2 className="mb-3 text-xl font-medium">7. Disclaimers and Limitation of Liability</h2>
                        <p className="mb-3 text-sm leading-relaxed text-muted-foreground">
                            The service is provided "as is" without warranties of any kind, express or implied.
                            We do not warrant that the service will be uninterrupted, error-free, or that defects
                            will be corrected.
                        </p>
                        <p className="text-sm leading-relaxed text-muted-foreground">
                            To the maximum extent permitted by law, we shall not be liable for any indirect,
                            incidental, special, or consequential damages arising from your use of the service.
                        </p>
                    </section>

                    <section className="mb-8">
                        <h2 className="mb-3 text-xl font-medium">8. Termination</h2>
                        <p className="text-sm leading-relaxed text-muted-foreground">
                            We reserve the right to suspend or terminate your account at any time for violations of
                            these terms. You may also delete your account at any time. Upon termination, your right
                            to use the service ceases immediately.
                        </p>
                    </section>

                    <section className="mb-8">
                        <h2 className="mb-3 text-xl font-medium">9. Changes to Terms</h2>
                        <p className="text-sm leading-relaxed text-muted-foreground">
                            We may update these Terms of Service from time to time. Continued use of the service
                            after changes constitutes acceptance of the new terms.
                        </p>
                    </section>

                    <section className="mb-8">
                        <h2 className="mb-3 text-xl font-medium">10. Contact</h2>
                        <p className="text-sm leading-relaxed text-muted-foreground">
                            For questions about these Terms of Service, contact us at{' '}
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
