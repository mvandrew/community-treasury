import { Head } from '@inertiajs/react';
import ChangePasswordForm from '@/components/change-password-form';
import Heading from '@/components/heading';
import type { Props as ManageTwoFactorProps } from '@/components/manage-two-factor';
import ManageTwoFactor from '@/components/manage-two-factor';
import { pageTitles } from '@/lib/interface-labels';
import { edit } from '@/routes/security';

type Props = {
    passwordRules: string;
} & ManageTwoFactorProps;

export default function Security(props: Props) {
    return (
        <>
            <Head title={pageTitles.security} />

            <h1 className="sr-only">{pageTitles.security}</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Смена пароля"
                    description="Используйте длинный уникальный пароль."
                />

                <ChangePasswordForm passwordRules={props.passwordRules} />
            </div>

            <ManageTwoFactor
                canManageTwoFactor={props.canManageTwoFactor}
                requiresConfirmation={props.requiresConfirmation}
                twoFactorEnabled={props.twoFactorEnabled}
            />
        </>
    );
}

Security.layout = {
    breadcrumbs: [
        {
            title: pageTitles.security,
            href: edit(),
        },
    ],
};
