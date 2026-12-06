// Components
import { Form, Head } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { login } from '@/routes';
import { email } from '@/routes/password';

const fieldClassName =
    'h-[46px] rounded-lg border-[#C5CCD8] bg-white px-3 text-[15px] text-[#14213D] shadow-none placeholder:text-[#8A94A6] focus-visible:border-[#1D4ED8] focus-visible:ring-2 focus-visible:ring-[#1D4ED8]/25 dark:border-[#C5CCD8] dark:bg-white dark:text-[#14213D]';

const labelClassName = 'mb-1.5 text-[13px] font-semibold text-[#14213D]';

const linkClassName =
    'font-semibold text-[#1D4ED8] no-underline hover:underline';

export default function ForgotPassword({ status }: { status?: string }) {
    return (
        <>
            <Head title="Forgot password" />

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

            {status && (
                <div className="mb-4 rounded-lg bg-[#DCFCE7] px-3 py-2.5 text-[13px] text-[#166534]">
                    {status}
                </div>
            )}

            <Form {...email.form()}>
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="email" className={labelClassName}>
                                Email address
                            </Label>
                            <Input
                                id="email"
                                type="email"
                                name="email"
                                autoComplete="off"
                                autoFocus
                                placeholder="email@example.com"
                                className={fieldClassName}
                            />

                            <InputError message={errors.email} className="mt-1.5" />
                        </div>

                        <div className="my-6 flex items-center justify-start">
                            <Button
                                className="h-[50px] w-full rounded-[10px] bg-[#C8102E] text-base font-bold text-white hover:bg-[#A50D26]"
                                disabled={processing}
                                data-test="email-password-reset-link-button"
                            >
                                {processing && (
                                    <LoaderCircle className="h-4 w-4 animate-spin" />
                                )}
                                Email password reset link
                            </Button>
                        </div>
                    </>
                )}
            </Form>

            <div className="space-x-1 text-center text-sm text-muted-foreground">
                <span>Or, return to</span>
                <TextLink href={login()} className={linkClassName}>
                    log in
                </TextLink>
            </div>
        </>
    );
}

ForgotPassword.layout = {
    title: 'Forgot password',
    description: 'Enter your email to receive a password reset link',
};
