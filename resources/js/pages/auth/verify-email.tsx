// Components
import { Form, Head } from '@inertiajs/react';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import { send } from '@/routes/verification';

export default function VerifyEmail({
    status,
    waiting,
}: {
    status?: string;
    waiting: boolean;
}) {
    return (
        <>
            <Head title="Email verification" />

            <p className="mb-4 text-center text-sm">
                Check your inbox and spam folder. Each verification link lasts
                24 hours. You can request another after it expires.
            </p>
            {status === 'verification-link-sent' && (
                <div className="mb-4 text-center text-sm font-medium text-green-600">
                    A new verification link has been sent to the email address
                    you provided during registration.
                </div>
            )}

            <Form {...send.form()} className="space-y-6 text-center">
                {({ processing, errors }) => (
                    <>
                        {errors.email && <p role="alert">{errors.email}</p>}
                        <Button
                            disabled={processing || waiting}
                            variant="secondary"
                        >
                            {processing && <Spinner />}
                            {waiting
                                ? 'Check your inbox'
                                : 'Resend verification email'}
                        </Button>

                        <TextLink
                            href={logout()}
                            className="mx-auto block text-sm"
                        >
                            Log out
                        </TextLink>
                    </>
                )}
            </Form>
        </>
    );
}

VerifyEmail.layout = {
    title: 'Email verification',
    description:
        'Please verify your email address by clicking on the link we just emailed to you.',
};
