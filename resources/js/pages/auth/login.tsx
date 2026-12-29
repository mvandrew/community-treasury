import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { actions, fieldLabels } from '@/lib/interface-labels';
import { store } from '@/routes/login';

type Props = {
    status?: string;
};

export default function Login({ status }: Props) {
    return (
        <>
            <Head title={actions.signIn} />

            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                className="flex flex-col gap-6"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-6">
                            <div className="grid gap-2">
                                <Label htmlFor="email">
                                    {fieldLabels.email}
                                </Label>
                                <Input
                                    id="email"
                                    type="email"
                                    onBlur={(event) => {
                                        event.currentTarget.value =
                                            event.currentTarget.value
                                                .trim()
                                                .toLowerCase();
                                    }}
                                    name="email"
                                    required
                                    autoFocus
                                    aria-invalid={Boolean(errors.email)}
                                    aria-describedby={
                                        errors.email
                                            ? 'login-email-error'
                                            : undefined
                                    }
                                    autoComplete="email"
                                    placeholder="email@example.com"
                                />
                                <InputError
                                    id="login-email-error"
                                    message={errors.email}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password">
                                    {fieldLabels.password}
                                </Label>
                                <PasswordInput
                                    id="password"
                                    name="password"
                                    required
                                    aria-invalid={Boolean(errors.password)}
                                    aria-describedby={
                                        errors.password
                                            ? 'login-password-error'
                                            : undefined
                                    }
                                    autoComplete="current-password"
                                />
                                <InputError
                                    id="login-password-error"
                                    message={errors.password}
                                />
                            </div>

                            <div className="flex items-center space-x-3">
                                <Checkbox id="remember" name="remember" />
                                <Label
                                    htmlFor="remember"
                                    className="min-h-11 cursor-pointer"
                                >
                                    Запомнить меня
                                </Label>
                            </div>

                            <Button
                                type="submit"
                                className="mt-4 min-h-11 w-full"
                                disabled={processing}
                                data-test="login-button"
                            >
                                {processing && <Spinner />}
                                {actions.signIn}
                            </Button>
                        </div>
                    </>
                )}
            </Form>

            {status && (
                <div className="mb-4 text-center text-sm font-medium text-green-600">
                    {status}
                </div>
            )}
        </>
    );
}

Login.layout = {
    title: 'Вход в учётную запись',
    description: 'Введите электронную почту и пароль',
};
