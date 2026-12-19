// Components
import { Form, Head } from '@inertiajs/react';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { actions } from '@/lib/interface-labels';
import { logout } from '@/routes';
import { send } from '@/routes/verification';

const title = 'Подтверждение электронной почты';

export default function VerifyEmail({ status }: { status?: string }) {
    return (
        <>
            <Head title={title} />

            {status === 'verification-link-sent' && (
                <div className="mb-4 text-center text-sm font-medium text-green-600">
                    Новая ссылка для подтверждения отправлена на вашу почту.
                </div>
            )}

            <Form {...send.form()} className="space-y-6 text-center">
                {({ processing }) => (
                    <>
                        <Button disabled={processing} variant="secondary">
                            {processing && <Spinner />}
                            {actions.resendVerification}
                        </Button>

                        <TextLink
                            href={logout()}
                            className="mx-auto block text-sm"
                        >
                            {actions.signOut}
                        </TextLink>
                    </>
                )}
            </Form>
        </>
    );
}

VerifyEmail.layout = {
    title,
    description: 'Подтвердите адрес электронной почты по ссылке из письма.',
};
