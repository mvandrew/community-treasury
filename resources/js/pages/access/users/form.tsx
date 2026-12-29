import { Head, Link, useForm } from '@inertiajs/react';
import { useRef } from 'react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { actions, pageTitles } from '@/lib/interface-labels';
import { index, password, store, update } from '@/routes/access/users';
import type { Account } from './index';

type Props = {
    account: Account | null;
    passwordRules: string;
    groups: { id: number; name: string }[];
    selected: number[];
};

type Assignment = {
    password: string;
    password_confirmation: string;
    must_change_password: boolean;
};

function PasswordFields({
    data,
    errors,
    onChange,
    rules,
}: {
    data: Assignment;
    errors: Partial<Record<keyof Assignment, string>>;
    onChange: <K extends keyof Assignment>(
        key: K,
        value: Assignment[K],
    ) => void;
    rules: string;
}) {
    return (
        <>
            <div className="grid gap-2">
                <Label htmlFor="password">Новый пароль</Label>
                <PasswordInput
                    id="password"
                    name="password"
                    autoComplete="new-password"
                    passwordrules={rules}
                    required
                    value={data.password}
                    onChange={(event) =>
                        onChange('password', event.target.value)
                    }
                    aria-invalid={Boolean(errors.password)}
                    aria-describedby={
                        errors.password ? 'password-error' : undefined
                    }
                />
                <InputError id="password-error" message={errors.password} />
            </div>
            <div className="grid gap-2">
                <Label htmlFor="password_confirmation">
                    Повторите новый пароль
                </Label>
                <PasswordInput
                    id="password_confirmation"
                    name="password_confirmation"
                    autoComplete="new-password"
                    passwordrules={rules}
                    required
                    value={data.password_confirmation}
                    onChange={(event) =>
                        onChange('password_confirmation', event.target.value)
                    }
                />
                <InputError message={errors.password_confirmation} />
            </div>
            <div>
                <Label className="min-h-11 cursor-pointer">
                    <Checkbox
                        checked={data.must_change_password}
                        onCheckedChange={(value) =>
                            onChange('must_change_password', value)
                        }
                    />
                    Потребовать смену пароля при следующем входе
                </Label>
                <InputError message={errors.must_change_password} />
            </div>
        </>
    );
}

const initialPassword = {
    password: '',
    password_confirmation: '',
    must_change_password: false,
};

function AssignPassword({ id, rules }: { id: number; rules: string }) {
    const form = useForm(initialPassword);
    const panel = useRef<HTMLDetailsElement>(null);

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.submit(password(id), {
            preserveScroll: true,
            onFinish: () => form.reset('password', 'password_confirmation'),
            onSuccess: () => {
                form.reset();

                if (panel.current) {
                    panel.current.open = false;
                }
            },
        });
    }

    return (
        <details
            ref={panel}
            className="border-t pt-4"
            onToggle={(event) => {
                if (!event.currentTarget.open) {
                    form.resetAndClearErrors();
                }
            }}
        >
            <summary className="min-h-11 cursor-pointer py-2 font-semibold">
                Задать новый пароль
            </summary>
            <form onSubmit={submit} className="space-y-5">
                <p className="text-sm text-muted-foreground">
                    Все сеансы пользователя завершатся. Прежний пароль, ключи
                    доступа и начатые проверки перестанут действовать. Настройка
                    второго фактора сохранится.
                </p>
                <PasswordFields
                    data={form.data}
                    errors={form.errors}
                    onChange={form.setData}
                    rules={rules}
                />
                <Button type="submit" disabled={form.processing}>
                    Заменить пароль
                </Button>
            </form>
        </details>
    );
}

export default function UserForm({
    account,
    groups,
    selected,
    passwordRules,
}: Props) {
    const title = account?.name ?? 'Создать пользователя';
    const form = useForm({
        name: account?.name ?? '',
        email: '',
        ...initialPassword,
        is_enabled: account?.is_enabled ?? true,
        groups: selected,
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (account) {
            form.transform(({ name, groups, is_enabled }) => ({
                name,
                groups,
                is_enabled,
            }));
            form.submit(update(account.id), { preserveScroll: true });
        } else {
            form.submit(store(), {
                onFinish: () => form.reset('password', 'password_confirmation'),
            });
        }
    }

    return (
        <div className="mx-auto w-full max-w-3xl space-y-6 p-4 sm:p-8">
            <Head title={title} />
            <Link
                href={index()}
                className="inline-block text-sm text-muted-foreground underline-offset-4 hover:underline"
            >
                {pageTitles.users}
            </Link>
            <div className="space-y-1">
                <h1 className="text-2xl font-semibold wrap-anywhere">
                    {title}
                </h1>
                {account && (
                    <p className="wrap-anywhere text-muted-foreground">
                        {account.email}
                    </p>
                )}
            </div>
            <form className="space-y-6" onSubmit={submit}>
                <div className="grid gap-2">
                    <Label htmlFor="user-name">Имя</Label>
                    <Input
                        id="user-name"
                        name="name"
                        required
                        maxLength={255}
                        value={form.data.name}
                        onChange={(event) =>
                            form.setData('name', event.target.value)
                        }
                        disabled={form.processing}
                        aria-invalid={Boolean(form.errors.name)}
                        aria-describedby={
                            form.errors.name ? 'user-name-error' : undefined
                        }
                    />
                    <InputError
                        id="user-name-error"
                        message={form.errors.name}
                    />
                </div>
                {!account && (
                    <div className="grid gap-2">
                        <Label htmlFor="email">Электронная почта</Label>
                        <Input
                            id="email"
                            name="email"
                            type="email"
                            autoComplete="off"
                            maxLength={255}
                            required
                            value={form.data.email}
                            onChange={(event) =>
                                form.setData('email', event.target.value)
                            }
                            aria-invalid={Boolean(form.errors.email)}
                            aria-describedby={
                                form.errors.email ? 'email-error' : undefined
                            }
                        />
                        <InputError
                            id="email-error"
                            message={form.errors.email}
                        />
                    </div>
                )}
                <div>
                    <Label className="min-h-11 cursor-pointer">
                        <Checkbox
                            checked={form.data.is_enabled}
                            disabled={form.processing}
                            onCheckedChange={(checked) =>
                                form.setData('is_enabled', checked)
                            }
                        />
                        Учётная запись активна
                    </Label>
                    {!form.data.is_enabled && account?.is_enabled && (
                        <p className="text-sm text-muted-foreground">
                            После сохранения все сеансы пользователя завершатся.
                        </p>
                    )}
                </div>
                <fieldset disabled={form.processing}>
                    <legend className="mb-2 font-semibold">
                        {pageTitles.userGroups}
                    </legend>
                    {groups.map((group) => (
                        <Label
                            key={group.id}
                            className="min-h-11 cursor-pointer"
                        >
                            <Checkbox
                                checked={form.data.groups.includes(group.id)}
                                onCheckedChange={(checked) =>
                                    form.setData(
                                        'groups',
                                        checked
                                            ? [...form.data.groups, group.id]
                                            : form.data.groups.filter(
                                                  (id) => id !== group.id,
                                              ),
                                    )
                                }
                            />
                            <span className="min-w-0 wrap-anywhere">
                                {group.name}
                            </span>
                        </Label>
                    ))}
                    <div role="alert">
                        <InputError message={form.errors.groups} />
                    </div>
                </fieldset>
                {!account && (
                    <PasswordFields
                        data={form.data}
                        errors={form.errors}
                        onChange={form.setData}
                        rules={passwordRules}
                    />
                )}
                <div className="flex flex-wrap items-center gap-3">
                    <Button type="submit" disabled={form.processing}>
                        {account ? actions.save : 'Создать пользователя'}
                    </Button>
                    {form.recentlySuccessful && !form.isDirty && (
                        <p
                            role="status"
                            className="text-sm text-muted-foreground"
                        >
                            Изменения сохранены.
                        </p>
                    )}
                </div>
            </form>
            {account && (
                <AssignPassword
                    key={account.id}
                    id={account.id}
                    rules={passwordRules}
                />
            )}
        </div>
    );
}
