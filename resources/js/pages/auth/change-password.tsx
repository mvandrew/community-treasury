import { Head, Link } from '@inertiajs/react';
import ChangePasswordForm from '@/components/change-password-form';
import { Button } from '@/components/ui/button';
import { actions } from '@/lib/interface-labels';
import { logout } from '@/routes';

const title = 'Смените пароль';

export default function ChangePassword({
    passwordRules,
}: {
    passwordRules: string;
}) {
    return (
        <div className="space-y-4">
            <Head title={title} />
            <ChangePasswordForm passwordRules={passwordRules} />
            <Button asChild variant="outline" className="w-full">
                <Link href={logout()} as="button">
                    {actions.signOut}
                </Link>
            </Button>
        </div>
    );
}

ChangePassword.layout = {
    title,
    description:
        'Введите назначенный пароль и выберите другой. До смены пароля доступен только выход.',
};
