import authDark from '@/assets/logo-auth-dark.svg';
import authLight from '@/assets/logo-auth.svg';
import sidebarDark from '@/assets/logo-sidebar-dark.svg';
import sidebarLight from '@/assets/logo-sidebar.svg';
import { useAppearance } from '@/hooks/use-appearance';
import type { ResolvedAppearance } from '@/hooks/use-appearance';

const logos = {
    auth: { light: authLight, dark: authDark },
    sidebar: { light: sidebarLight, dark: sidebarDark },
};

type AppLogoIconProps = {
    className?: string;
    variant?: keyof typeof logos;
    appearance?: ResolvedAppearance;
};

export default function AppLogoIcon({
    className,
    variant = 'auth',
    appearance,
}: AppLogoIconProps) {
    const { resolvedAppearance } = useAppearance();

    return (
        <img
            src={logos[variant][appearance ?? resolvedAppearance]}
            className={className}
            alt=""
        />
    );
}
