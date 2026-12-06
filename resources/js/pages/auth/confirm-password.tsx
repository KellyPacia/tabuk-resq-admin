import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/password/confirm';

const fieldClassName =
    'h-[46px] rounded-lg border-[#C5CCD8] bg-white px-3 text-[15px] text-[#14213D] shadow-none placeholder:text-[#8A94A6] focus-visible:border-[#1D4ED8] focus-visible:ring-2 focus-visible:ring-[#1D4ED8]/25 dark:border-[#C5CCD8] dark:bg-white dark:text-[#14213D]';

const labelClassName = 'mb-1.5 text-[13px] font-semibold text-[#14213D]';

export default function ConfirmPassword() {
    return (
        <>
            <Head title="Confirm password" />

            <div className="mb-5 flex flex-col items-center gap-3">
                <img
                    src="/images/tabukresq-logo-light.svg"
                    alt="TABUK RESQ logo"
                    style={{ width: 60 }}
                />
                <div
                    style={{
                        fontFamily: "'Archivo', sans-serif",
                        fontWeight: 900,
                        fontSize: 20,
                        lineHeight: 1,
                        letterSpacing: '0.5px',
                    }}
                >
                    <span style={{ color: '#0B2545' }}>TABUK</span>{' '}
                    <span style={{ color: '#D62828' }}>RESQ</span>
                </div>
            </div>

            <Form {...store.form()} resetOnSuccess={['password']}>
                {({ processing, errors }) => (
                    <div className="grid gap-3.5">
                        <div>
                            <Label htmlFor="password" className={labelClassName}>
                                Password
                            </Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                placeholder="Password"
                                autoComplete="current-password"
                                autoFocus
                                className={fieldClassName}
                            />

                            <InputError message={errors.password} className="mt-1.5" />
                        </div>

                        <Button
                            className="h-[50px] w-full rounded-[10px] bg-[#C8102E] text-base font-bold text-white hover:bg-[#A50D26]"
                            disabled={processing}
                            data-test="confirm-password-button"
                        >
                            {processing && <Spinner />}
                            Confirm password
                        </Button>
                    </div>
                )}
            </Form>
        </>
    );
}

ConfirmPassword.layout = {
    title: 'Confirm password',
    description:
        'This is a secure area of the application. Please confirm your password before continuing.',
};
