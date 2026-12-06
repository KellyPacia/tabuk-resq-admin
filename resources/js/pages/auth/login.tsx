import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TeamInvitationAlert from '@/components/team-invitation-alert';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { register } from '@/routes';
import { store } from '@/routes/login';
import { request } from '@/routes/password';
import type { TeamInvitationContext } from '@/types';

type Props = {
    status?: string;
    canResetPassword: boolean;
    canRegister?: boolean;
    teamInvitation?: TeamInvitationContext | null;
};

const fieldClassName =
    'h-[46px] rounded-lg border-[#C5CCD8] bg-white px-3 text-[15px] text-[#14213D] shadow-none placeholder:text-[#8A94A6] focus-visible:border-[#1D4ED8] focus-visible:ring-2 focus-visible:ring-[#1D4ED8]/25 dark:border-[#C5CCD8] dark:bg-white dark:text-[#14213D]';

const labelClassName = 'mb-1.5 text-[13px] font-semibold text-[#14213D]';

const linkClassName =
    'font-semibold text-[#1D4ED8] no-underline hover:underline';

export default function Login({
    status,
    canResetPassword,
    canRegister,
    teamInvitation,
}: Props) {
    return (
        <>
            <Head title="Log in" />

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
                {...store.form()}
                resetOnSuccess={['password']}
                className="mt-1"
            >
                {({ processing, errors }) => (
                    <div className="grid gap-3.5">
                        {teamInvitation && (
                            <TeamInvitationAlert
                                invitation={teamInvitation}
                                action="Log in"
                            />
                        )}

                        {status && (
                            <div className="rounded-lg bg-[#DCFCE7] px-3 py-2.5 text-[13px] text-[#166534]">
                                {status}
                            </div>
                        )}

                        <div>
                            <Label htmlFor="email" className={labelClassName}>
                                Email or mobile number
                            </Label>
                            <Input
                                id="email"
                                type="text"
                                name="email"
                                required
                                autoFocus
                                tabIndex={1}
                                autoComplete="username"
                                placeholder="Email or 09171234567"
                                className={fieldClassName}
                            />
                            <InputError
                                message={errors.email}
                                className="mt-1.5"
                            />
                        </div>

                        <div>
                            <Label
                                htmlFor="password"
                                className={labelClassName}
                            >
                                Password
                            </Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                required
                                tabIndex={2}
                                autoComplete="current-password"
                                placeholder="Password"
                                showToggleText
                                className={fieldClassName}
                            />
                            <InputError
                                message={errors.password}
                                className="mt-1.5"
                            />
                        </div>

                        <div className="flex items-center justify-between text-[13px]">
                            <label
                                htmlFor="remember"
                                className="flex min-h-9 items-center gap-2 font-normal text-[#14213D]"
                            >
                                <Checkbox
                                    id="remember"
                                    name="remember"
                                    tabIndex={3}
                                    className="size-[18px] rounded-[4px] border-[#C5CCD8] data-[state=checked]:border-[#C8102E] data-[state=checked]:bg-[#C8102E]"
                                />
                                Remember me
                            </label>

                            {canResetPassword && (
                                <TextLink
                                    href={request()}
                                    className={linkClassName}
                                    tabIndex={5}
                                >
                                    Forgot password?
                                </TextLink>
                            )}
                        </div>

                        <Button
                            type="submit"
                            className="h-[50px] w-full rounded-[10px] bg-[#C8102E] text-base font-bold text-white hover:bg-[#A50D26]"
                            tabIndex={4}
                            disabled={processing}
                            data-test="login-button"
                        >
                            {processing && <Spinner />}
                            Log in
                        </Button>

                        {canRegister && (
                            <div className="text-center text-[13px]">
                                <TextLink
                                    href={register()}
                                    className={linkClassName}
                                >
                                    Need an admin account? Request access
                                </TextLink>
                            </div>
                        )}

                    </div>
                )}
            </Form>
        </>
    );
}

Login.layout = {
    title: 'Log in',
    description: 'Use your CDRRMO account.',
};
