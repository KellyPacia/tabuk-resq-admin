import { Head, router, usePage } from '@inertiajs/react';
import { ExternalLink, Pencil, Plus, Search, ShieldCheck, Trash2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dashboard } from '@/routes';

type HospitalRow = {
    id: number;
    name: string;
    address: string | null;
    phone: string | null;
    latitude: number | null;
    longitude: number | null;
    isActive: boolean;
    isVerified: boolean;
    source: string;
    mapUrl: string;
    isOutsideTabuk: boolean;
};

type Paginator<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

type Filters = {
    search: string;
    status: string;
};

type Props = {
    hospitals: Paginator<HospitalRow>;
    filters: Filters;
    statuses: string[];
    map: {
        cityUrl: string;
    };
    stats: {
        total: number;
        active: number;
        verified: number;
        imported: number;
    };
};

type HospitalForm = {
    name: string;
    address: string;
    phone: string;
    latitude: string;
    longitude: string;
};

const EMPTY_FORM: HospitalForm = {
    name: '',
    address: '',
    phone: '',
    latitude: '',
    longitude: '',
};

function SummaryCard({
    label,
    value,
    accent,
}: {
    label: string;
    value: number;
    accent: string;
}) {
    return (
        <Card className={`gap-1 border-t-4 py-4 ${accent}`}>
            <CardContent>
                <span className="text-[13px] text-muted-foreground">
                    {label}
                </span>
                <div className="text-3xl font-semibold tabular-nums">
                    {value}
                </div>
            </CardContent>
        </Card>
    );
}

export default function Hospitals({
    hospitals,
    filters,
    statuses,
    map,
    stats,
}: Props) {
    const { currentTeam, errors } = usePage<{
        currentTeam: { slug: string } | null;
        errors: Record<string, string>;
    }>().props;
    const [search, setSearch] = useState(filters.search);
    const [editingId, setEditingId] = useState<number | null>(null);
    const [form, setForm] = useState<HospitalForm>(EMPTY_FORM);

    const hospitalsPath = currentTeam ? `/${currentTeam.slug}/hospitals` : '/';

    const applyFilters = (overrides: Partial<Filters>) => {
        const next = { ...filters, search, ...overrides };
        const params = Object.fromEntries(
            Object.entries(next).filter(([, value]) => value !== ''),
        );

        router.get(hospitalsPath, params, {
            preserveScroll: true,
            preserveState: true,
            replace: true,
        });
    };

    const submitSearch = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        applyFilters({});
    };

    const setField = (field: keyof HospitalForm, value: string) => {
        setForm((current) => ({ ...current, [field]: value }));
    };

    const resetForm = () => {
        setEditingId(null);
        setForm(EMPTY_FORM);
    };

    const startEditing = (hospital: HospitalRow) => {
        setEditingId(hospital.id);
        setForm({
            name: hospital.name,
            address: hospital.address ?? '',
            phone: hospital.phone ?? '',
            latitude: hospital.latitude === null ? '' : String(hospital.latitude),
            longitude:
                hospital.longitude === null ? '' : String(hospital.longitude),
        });
    };

    const submitForm = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        const options = {
            preserveScroll: true,
            onSuccess: resetForm,
        };

        if (editingId === null) {
            router.post(hospitalsPath, form, options);

            return;
        }

        router.patch(`${hospitalsPath}/${editingId}`, form, options);
    };

    const toggleActive = (hospital: HospitalRow) => {
        router.patch(
            `${hospitalsPath}/${hospital.id}/active`,
            {},
            { preserveScroll: true },
        );
    };

    const verify = (hospital: HospitalRow) => {
        router.patch(
            `${hospitalsPath}/${hospital.id}/verify`,
            {},
            { preserveScroll: true },
        );
    };

    const remove = (hospital: HospitalRow) => {
        if (!window.confirm(`Delete "${hospital.name}"?`)) {
            return;
        }

        router.delete(`${hospitalsPath}/${hospital.id}`, {
            preserveScroll: true,
        });
    };

    const goToPage = (url: string | null) => {
        if (!url) {
            return;
        }

        router.get(url, {}, { preserveScroll: true, preserveState: true });
    };

    const hasFilters = filters.search !== '' || filters.status !== '';

    return (
        <>
            <Head title="Hospitals" />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <header className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Hospitals
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            The destinations responders can transport patients
                            to. Imported OpenStreetMap pins stay out of dispatch
                            until an operator verifies them.
                        </p>
                    </div>
                    <Button variant="outline" asChild>
                        <a
                            href={map.cityUrl}
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            <ExternalLink aria-hidden="true" />
                            Open Tabuk map
                        </a>
                    </Button>
                </header>

                <section
                    className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4"
                    aria-label="Hospital figures"
                >
                    <SummaryCard
                        label="Hospitals on file"
                        value={stats.total}
                        accent="border-t-[#14213D]"
                    />
                    <SummaryCard
                        label="Active for dispatch"
                        value={stats.active}
                        accent="border-t-green-700"
                    />
                    <SummaryCard
                        label="Verified"
                        value={stats.verified}
                        accent="border-t-blue-700"
                    />
                    <SummaryCard
                        label="From OpenStreetMap"
                        value={stats.imported}
                        accent="border-t-red-600"
                    />
                </section>

                <Card className="gap-3 py-4">
                    <CardHeader>
                        <CardTitle className="text-base">
                            {editingId === null
                                ? 'Add a hospital'
                                : 'Edit hospital'}
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <form
                            className="grid gap-3 md:grid-cols-2 xl:grid-cols-5"
                            onSubmit={submitForm}
                        >
                            <div className="flex flex-col gap-1.5 xl:col-span-2">
                                <Label htmlFor="hospital-name">Name</Label>
                                <Input
                                    id="hospital-name"
                                    value={form.name}
                                    onChange={(event) =>
                                        setField('name', event.target.value)
                                    }
                                    required
                                />
                                {errors.name && (
                                    <p className="text-xs text-destructive">
                                        {errors.name}
                                    </p>
                                )}
                            </div>

                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="hospital-address">
                                    Address
                                </Label>
                                <Input
                                    id="hospital-address"
                                    value={form.address}
                                    onChange={(event) =>
                                        setField('address', event.target.value)
                                    }
                                />
                            </div>

                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="hospital-phone">Phone</Label>
                                <Input
                                    id="hospital-phone"
                                    value={form.phone}
                                    onChange={(event) =>
                                        setField('phone', event.target.value)
                                    }
                                />
                            </div>

                            <div className="grid grid-cols-2 gap-3">
                                <div className="flex flex-col gap-1.5">
                                    <Label htmlFor="hospital-latitude">
                                        Latitude
                                    </Label>
                                    <Input
                                        id="hospital-latitude"
                                        value={form.latitude}
                                        onChange={(event) =>
                                            setField(
                                                'latitude',
                                                event.target.value,
                                            )
                                        }
                                        inputMode="decimal"
                                        placeholder="17.4137"
                                    />
                                </div>
                                <div className="flex flex-col gap-1.5">
                                    <Label htmlFor="hospital-longitude">
                                        Longitude
                                    </Label>
                                    <Input
                                        id="hospital-longitude"
                                        value={form.longitude}
                                        onChange={(event) =>
                                            setField(
                                                'longitude',
                                                event.target.value,
                                            )
                                        }
                                        inputMode="decimal"
                                        placeholder="121.4440"
                                    />
                                </div>
                            </div>

                            {(errors.latitude || errors.longitude) && (
                                <p className="text-xs text-destructive md:col-span-2 xl:col-span-5">
                                    {errors.latitude ?? errors.longitude}
                                </p>
                            )}

                            <div className="flex items-end gap-2 md:col-span-2 xl:col-span-5">
                                <Button type="submit">
                                    {editingId === null ? (
                                        <>
                                            <Plus aria-hidden="true" />
                                            Add hospital
                                        </>
                                    ) : (
                                        'Save changes'
                                    )}
                                </Button>
                                {editingId !== null && (
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        onClick={resetForm}
                                    >
                                        Cancel
                                    </Button>
                                )}
                            </div>
                        </form>
                    </CardContent>
                </Card>

                <Card className="gap-3 py-4">
                    <CardHeader className="flex-col gap-3 md:flex-row md:items-end md:justify-between">
                        <CardTitle className="text-base">
                            Hospital table
                        </CardTitle>

                        <form
                            className="flex flex-wrap items-center gap-2"
                            onSubmit={submitSearch}
                        >
                            <div className="relative">
                                <Search
                                    aria-hidden="true"
                                    className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                                />
                                <Input
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                    className="w-60 pl-8"
                                    placeholder="Hospital, address or phone"
                                    aria-label="Search hospitals"
                                />
                            </div>

                            <select
                                value={filters.status}
                                onChange={(event) =>
                                    applyFilters({
                                        status: event.target.value,
                                    })
                                }
                                className="h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs"
                                aria-label="Filter by status"
                            >
                                <option value="">All statuses</option>
                                {statuses.map((status) => (
                                    <option key={status} value={status}>
                                        {status.charAt(0).toUpperCase() +
                                            status.slice(1)}
                                    </option>
                                ))}
                            </select>

                            <Button type="submit" variant="outline">
                                Search
                            </Button>

                            {hasFilters && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    onClick={() => {
                                        setSearch('');
                                        router.get(
                                            hospitalsPath,
                                            {},
                                            {
                                                preserveScroll: true,
                                                preserveState: true,
                                                replace: true,
                                            },
                                        );
                                    }}
                                >
                                    Clear
                                </Button>
                            )}
                        </form>
                    </CardHeader>

                    <CardContent className="overflow-x-auto">
                        <table className="w-full min-w-[980px] text-sm">
                            <thead>
                                <tr className="text-left text-xs text-muted-foreground">
                                    <th className="py-2 pr-3 font-medium">
                                        Hospital
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Address
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Contact
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Coordinates
                                    </th>
                                    <th className="py-2 pr-3 font-medium">
                                        Status
                                    </th>
                                    <th className="py-2 font-medium">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                {hospitals.data.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={6}
                                            className="py-8 text-center text-muted-foreground"
                                        >
                                            No hospitals match these filters
                                        </td>
                                    </tr>
                                ) : (
                                    hospitals.data.map((hospital) => (
                                        <tr
                                            key={hospital.id}
                                            className="border-t border-border"
                                        >
                                            <td className="py-3 pr-3 align-top">
                                                <div className="font-medium">
                                                    {hospital.name}
                                                </div>
                                                <a
                                                    href={hospital.mapUrl}
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    className="text-xs text-muted-foreground underline-offset-4 hover:underline"
                                                >
                                                    {hospital.source === 'osm'
                                                        ? 'OpenStreetMap'
                                                        : 'Added by staff'}
                                                </a>
                                            </td>
                                            <td className="py-3 pr-3 align-top">
                                                {hospital.address ?? '—'}
                                            </td>
                                            <td className="py-3 pr-3 align-top">
                                                {hospital.phone ?? '—'}
                                            </td>
                                            <td className="py-3 pr-3 align-top">
                                                {hospital.latitude !== null &&
                                                hospital.longitude !== null ? (
                                                    <span className="font-mono text-xs">
                                                        {hospital.latitude.toFixed(
                                                            5,
                                                        )}
                                                        ,{' '}
                                                        {hospital.longitude.toFixed(
                                                            5,
                                                        )}
                                                    </span>
                                                ) : (
                                                    <span className="text-xs text-muted-foreground">
                                                        Not pinned yet
                                                    </span>
                                                )}
                                            </td>
                                            <td className="py-3 pr-3 align-top">
                                                <div className="flex flex-wrap gap-1">
                                                    <Badge
                                                        variant={
                                                            hospital.isActive
                                                                ? 'default'
                                                                : 'outline'
                                                        }
                                                    >
                                                        {hospital.isActive
                                                            ? 'Active'
                                                            : 'Inactive'}
                                                    </Badge>
                                                    <Badge
                                                        variant={
                                                            hospital.isVerified
                                                                ? 'secondary'
                                                                : 'outline'
                                                        }
                                                    >
                                                        {hospital.isVerified
                                                            ? 'Verified'
                                                            : 'Unverified'}
                                                    </Badge>
                                                    {hospital.isOutsideTabuk && (
                                                        <Badge variant="destructive">
                                                            Outside Tabuk
                                                        </Badge>
                                                    )}
                                                </div>
                                            </td>
                                            <td className="py-3 align-top">
                                                <div className="flex flex-wrap gap-1">
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() =>
                                                            startEditing(
                                                                hospital,
                                                            )
                                                        }
                                                    >
                                                        <Pencil aria-hidden="true" />
                                                        Edit
                                                    </Button>
                                                    {!hospital.isVerified && (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() =>
                                                                verify(hospital)
                                                            }
                                                        >
                                                            <ShieldCheck aria-hidden="true" />
                                                            Verify
                                                        </Button>
                                                    )}
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant={
                                                            hospital.isActive
                                                                ? 'ghost'
                                                                : 'outline'
                                                        }
                                                        onClick={() =>
                                                            toggleActive(
                                                                hospital,
                                                            )
                                                        }
                                                    >
                                                        {hospital.isActive
                                                            ? 'Deactivate'
                                                            : 'Activate'}
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="destructive"
                                                        onClick={() =>
                                                            remove(hospital)
                                                        }
                                                    >
                                                        <Trash2 aria-hidden="true" />
                                                        Delete
                                                    </Button>
                                                </div>
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>

                        <div className="mt-3 flex flex-wrap items-center justify-between gap-3 border-t border-border pt-3 text-sm">
                            <span className="text-muted-foreground">
                                {hospitals.total === 0
                                    ? 'No hospitals to show'
                                    : `Showing ${hospitals.from ?? 0}–${hospitals.to ?? 0} of ${hospitals.total}`}
                            </span>

                            <div className="flex items-center gap-2">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={!hospitals.prev_page_url}
                                    onClick={() =>
                                        goToPage(hospitals.prev_page_url)
                                    }
                                >
                                    Previous
                                </Button>
                                <span className="text-muted-foreground">
                                    Page {hospitals.current_page} of{' '}
                                    {hospitals.last_page}
                                </span>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={!hospitals.next_page_url}
                                    onClick={() =>
                                        goToPage(hospitals.next_page_url)
                                    }
                                >
                                    Next
                                </Button>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

Hospitals.layout = (
    props: Props & { currentTeam?: { slug: string } | null },
) => ({
    breadcrumbs: [
        {
            title: 'TABUK RESQ',
            href: props.currentTeam ? dashboard(props.currentTeam.slug) : '/',
        },
        {
            title: 'Hospitals',
            href: props.currentTeam
                ? `/${props.currentTeam.slug}/hospitals`
                : '/',
        },
    ],
});
