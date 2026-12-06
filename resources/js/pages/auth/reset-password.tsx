import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { update } from '@/routes/password';

type Props = {
    token: string;
    email: string;
    passwordRules: string;
};

const fieldClassName =
    'h-[46px] rounded-lg border-[#C5CCD8] bg-white px-3 text-[15px] text-[#14213D] shadow-none placeholder:text-[#8A94A6] focus-visible:border-[#1D4ED8] focus-visible:ring-2 focus-visible:ring-[#1D4ED8]/25 dark:border-[#C5CCD8] dark:bg-white dark:text-[#14213D]';

const labelClassName = 'mb-1.5 text-[13px] font-semibold text-[#14213D]';

export default function ResetPassword({ token, email, passwordRules }: Props) {
    return (
        <>
            <Head title="Reset password" />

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

            <Form
                {...update.form()}
                transform={(data) => ({ ...data, token, email })}
                resetOnSuccess={['password', 'password_confirmation']}
            >
                {({ processing, errors }) => (
                    <div className="grid gap-3.5">
                        <div>
                            <Label htmlFor="email" className={labelClassName}>
                                Email
                            </Label>
                            <Input
                                id="email"
                                type="email"
                                name="email"
                                autoComplete="email"
                                value={email}
                                readOnly
                                className={fieldClassName}
                            />
                            <InputError
                                message={errors.email}
                                className="mt-1.5"
                            />
                        </div>

                        <div>
                            <Label htmlFor="password" className={labelClassName}>
                                Password
                            </Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                autoComplete="new-password"
                                autoFocus
                                placeholder="Password"
                                passwordrules={passwordRules}
                                className={fieldClassName}
                            />
                            <InputError message={errors.password} className="mt-1.5" />
                        </div>

                        <div>
                            <Label
                                htmlFor="password_confirmation"
                                className={labelClassName}
                            >
                                Confirm password
                            </Label>
                            <PasswordInput
                                id="password_confirmation"
                                name="password_confirmation"
                                autoComplete="new-password"
                                placeholder="Confirm password"
                                passwordrules={passwordRules}
                                className={fieldClassName}
                            />
                            <InputError
                                message={errors.password_confirmation}
                                className="mt-1.5"
                            />
                        </div>

                        <Button
                            type="submit"
                            className="h-[50px] w-full rounded-[10px] bg-[#C8102E] text-base font-bold text-white hover:bg-[#A50D26]"
                            disabled={processing}
                            data-test="reset-password-button"
                        >
                            {processing && <Spinner />}
                            Reset password
                        </Button>
                    </div>
                )}
            </Form>
        </>
    );
}

ResetPassword.layout = {
    title: 'Reset password',
    description: 'Please enter your new password below',
};
