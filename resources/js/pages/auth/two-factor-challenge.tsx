import { Form, Head, setLayoutProps } from '@inertiajs/react';
import { REGEXP_ONLY_DIGITS } from 'input-otp';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { OTP_MAX_LENGTH } from '@/hooks/use-two-factor-auth';
import { actions, fieldLabels, pageTitles } from '@/lib/interface-labels';
import { store } from '@/routes/two-factor/login';

export default function TwoFactorChallenge() {
    setLayoutProps({
        title: fieldLabels.authenticationCode,
        description: 'Введите код из приложения-аутентификатора.',
    });

    return (
        <>
            <Head title={pageTitles.twoFactor} />

            <Form
                {...store.form()}
                className="space-y-4"
                resetOnError
                resetOnSuccess
            >
                {({ errors, processing }) => (
                    <>
                        <div className="flex flex-col items-center gap-3 text-center">
                            <InputOTP
                                name="code"
                                aria-label={fieldLabels.authenticationCode}
                                maxLength={OTP_MAX_LENGTH}
                                disabled={processing}
                                pattern={REGEXP_ONLY_DIGITS}
                                autoFocus
                            >
                                <InputOTPGroup>
                                    {Array.from(
                                        { length: OTP_MAX_LENGTH },
                                        (_, index) => (
                                            <InputOTPSlot
                                                key={index}
                                                index={index}
                                            />
                                        ),
                                    )}
                                </InputOTPGroup>
                            </InputOTP>
                            <InputError message={errors.code} />
                        </div>

                        <Button
                            type="submit"
                            className="w-full"
                            disabled={processing}
                        >
                            {actions.continue}
                        </Button>
                    </>
                )}
            </Form>
        </>
    );
}
