import { Form, Head, usePage } from '@inertiajs/react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { actions, fieldLabels, pageTitles } from '@/lib/interface-labels';
import { edit } from '@/routes/profile';

const methods = {
    email: 'Код по электронной почте',
    totp: 'Код из приложения-аутентификатора',
};

export default function Profile({
    twoFactorMethod,
}: {
    twoFactorMethod: keyof typeof methods | null;
}) {
    const { auth } = usePage().props;

    return (
        <div className="space-y-6">
            <Head title={pageTitles.profile} />
            <h1 className="sr-only">{pageTitles.profile}</h1>
            <Heading variant="small" title={pageTitles.profile} />
            <dl className="grid gap-4 text-sm">
                <div className="space-y-1">
                    <dt className="text-muted-foreground">
                        {fieldLabels.email}
                    </dt>
                    <dd className="wrap-anywhere">{auth.user.email}</dd>
                </div>
                <div className="space-y-1">
                    <dt className="text-muted-foreground">
                        {pageTitles.twoFactor}
                    </dt>
                    <dd>
                        {twoFactorMethod
                            ? `Включена. ${methods[twoFactorMethod]}`
                            : 'Выключена'}
                    </dd>
                </div>
            </dl>
            <Form
                {...ProfileController.update.form()}
                options={{ preserveScroll: true }}
                className="space-y-6"
            >
                {({ processing, errors, recentlySuccessful }) => (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="name">Имя</Label>
                            <Input
                                id="name"
                                defaultValue={auth.user.name}
                                name="name"
                                autoComplete="name"
                                required
                                maxLength={255}
                                aria-invalid={Boolean(errors.name)}
                                aria-describedby={
                                    errors.name ? 'name-error' : undefined
                                }
                            />
                            <InputError id="name-error" message={errors.name} />
                        </div>
                        <div className="flex flex-wrap items-center gap-3">
                            <Button
                                disabled={processing}
                                data-test="update-profile-button"
                            >
                                {actions.save}
                            </Button>
                            {recentlySuccessful && (
                                <p
                                    className="text-sm text-muted-foreground"
                                    role="status"
                                >
                                    Имя сохранено.
                                </p>
                            )}
                        </div>
                    </>
                )}
            </Form>
        </div>
    );
}

Profile.layout = {
    breadcrumbs: [{ title: pageTitles.profile, href: edit() }],
};
