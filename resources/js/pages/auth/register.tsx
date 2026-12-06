import { Head, Link, useForm } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';

const fieldClassName =
    'h-[46px] rounded-lg border-[#C5CCD8] bg-white px-3 text-[15px] text-[#14213D] shadow-none placeholder:text-[#8A94A6] focus-visible:border-[#1D4ED8] focus-visible:ring-2 focus-visible:ring-[#1D4ED8]/25 dark:border-[#C5CCD8] dark:bg-white dark:text-[#14213D]';

const labelClassName = 'mb-1.5 text-[13px] font-semibold text-[#14213D]';

export default function Register() {
    const { data, setData, post, processing, errors, reset } = useForm({
        name: '',
        email: '',
        phone: '',
        password: '',
        password_confirmation: '',
        data_privacy_consent: false,
    });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();

        post('/register', {
            onFinish: () => reset('password', 'password_confirmation'),
        });
    };

    return (
        <>
            <Head title="Request admin access" />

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

            <div className="mb-4 rounded-lg bg-[#FEF3C7] px-3 py-2.5 text-[13px] text-[#92400E]">
                New admin accounts need approval from an existing administrator.
            </div>

            <form onSubmit={submit} className="mt-1">
                <div className="grid gap-3.5">
                    <div>
                        <Label htmlFor="name" className={labelClassName}>
                            Full name
                        </Label>
                        <Input
                            id="name"
                            name="name"
                            value={data.name}
                            onChange={(event) =>
                                setData('name', event.target.value)
                            }
                            required
                            autoFocus
                            autoComplete="name"
                            placeholder="Juan Dela Cruz"
                            className={fieldClassName}
                        />
                        <InputError message={errors.name} className="mt-1.5" />
                    </div>

                    <div>
                        <Label htmlFor="email" className={labelClassName}>
                            Email address
                        </Label>
                        <Input
                            id="email"
                            type="email"
                            name="email"
                            value={data.email}
                            onChange={(event) =>
                                setData('email', event.target.value)
                            }
                            required
                            autoComplete="username"
                            placeholder="name@cddrmo.gov.ph"
                            className={fieldClassName}
                        />
                        <InputError message={errors.email} className="mt-1.5" />
                    </div>

                    <div>
                        <Label htmlFor="phone" className={labelClassName}>
                            Mobile number
                        </Label>
                        <Input
                            id="phone"
                            type="tel"
                            name="phone"
                            value={data.phone}
                            onChange={(event) =>
                                setData('phone', event.target.value)
                            }
                            required
                            autoComplete="tel"
                            placeholder="09171234567"
                            className={fieldClassName}
                        />
                        <InputError message={errors.phone} className="mt-1.5" />
                    </div>

                    <div>
                        <Label htmlFor="password" className={labelClassName}>
                            Password
                        </Label>
                        <PasswordInput
                            id="password"
                            name="password"
                            value={data.password}
                            onChange={(event) =>
                                setData('password', event.target.value)
                            }
                            required
                            autoComplete="new-password"
                            placeholder="Password"
                            showToggleText
                            className={fieldClassName}
                        />
                        <InputError
                            message={errors.password}
                            className="mt-1.5"
                        />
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
                            value={data.password_confirmation}
                            onChange={(event) =>
                                setData(
                                    'password_confirmation',
                                    event.target.value,
                                )
                            }
                            required
                            autoComplete="new-password"
                            placeholder="Confirm password"
                            showToggleText
                            className={fieldClassName}
                        />
                    </div>

                    <label className="flex items-start gap-2 text-[13px] font-normal text-[#14213D]">
                        <Checkbox
                            name="data_privacy_consent"
                            checked={data.data_privacy_consent}
                            onCheckedChange={(checked) =>
                                setData('data_privacy_consent', checked === true)
                            }
                            className="mt-0.5 size-[18px] rounded-[4px] border-[#C5CCD8] data-[state=checked]:border-[#C8102E] data-[state=checked]:bg-[#C8102E]"
                        />
                        <span>
                            I agree to the Data Privacy Act handling of my
                            personal data.
                        </span>
                    </label>
                    <InputError message={errors.data_privacy_consent} />

                    <Button
                        type="submit"
                        className="h-[50px] w-full rounded-[10px] bg-[#C8102E] text-base font-bold text-white hover:bg-[#A50D26]"
                        disabled={processing}
                    >
                        {processing && <Spinner />}
                        Request admin account
                    </Button>

                    <p className="text-center text-[13px] text-[#5A6474]">
                        Already have an account?{' '}
                        <Link
                            href="/login"
                            className="font-semibold text-[#1D4ED8] no-underline hover:underline"
                        >
                            Log in
                        </Link>
                    </p>
                </div>
            </form>
        </>
    );
}

Register.layout = {
    title: 'Request admin access',
    description: 'Registration needs approval by an existing administrator.',
};
