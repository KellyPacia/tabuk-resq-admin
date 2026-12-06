import { Head, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { formatDateTime } from '@/lib/datetime';
import { dashboard } from '@/routes';
import TemporaryPasswordDialog, {
    type TemporaryPassword,
} from '@/components/temporary-password-dialog';

type UserRow = {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    role: string;
    responderStatus: string;
    isActive: boolean;
    createdAt: string | null;
    isSelf: boolean;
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

type Props = {
    users: Paginator<UserRow>;
    filters: {
        search: string;
        role: string;
    };
};

export default function UsersIndex({ users, filters }: Props) {
    const page = usePage<{
        currentTeam: { slug: string } | null;
    }>();
    const currentTeam = page.props.currentTeam;
    const flash = page.flash as { temporaryPassword?: TemporaryPassword } | undefined;

    const [search, setSearch] = useState(filters.search ?? '');
    const [role, setRole] = useState(filters.role ?? 'all');
    const [roleTarget, setRoleTarget] = useState<UserRow | null>(null);
    const [newRole, setNewRole] = useState('citizen');
    const [temporaryPassword, setTemporaryPassword] = useState<TemporaryPassword | null>(null);
    const [createOpen, setCreateOpen] = useState(false);
    const [newStaffName, setNewStaffName] = useState('');
    const [newStaffEmail, setNewStaffEmail] = useState('');
    const [newStaffPhone, setNewStaffPhone] = useState('');
    const [newStaffRole, setNewStaffRole] = useState('admin');

    const base = currentTeam ? `/${currentTeam.slug}` : '';

    useEffect(() => {
        if (flash?.temporaryPassword) {
            setTemporaryPassword(flash.temporaryPassword);
        }
    }, [flash]);

    const applyFilters = () => {
        router.get(
            `${base}/users`,
            { search, role },
            { preserveState: true, replace: true },
        );
    };

    const toggleActive = (user: UserRow) => {
        router.patch(
            `${base}/users/${user.id}/active`,
            { is_active: !user.isActive },
            { preserveScroll: true },
        );
    };

    const changeRole = (user: UserRow) => {
        setRoleTarget(user);
        setNewRole(user.role);
    };

    const confirmRole = () => {
        if (!roleTarget) {
            return;
        }

        router.patch(
            `${base}/users/${roleTarget.id}/role`,
            { role: newRole },
            {
                preserveScroll: true,
                onSuccess: () => setRoleTarget(null),
            },
        );
    };

    const resetPassword = (user: UserRow) => {
        router.post(
            `${base}/users/${user.id}/reset-password`,
            {},
            { preserveScroll: true },
        );
    };

    const createStaff = () => {
        router.post(
            `${base}/users`,
            {
                name: newStaffName,
                email: newStaffEmail,
                phone: newStaffPhone,
                role: newStaffRole,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setCreateOpen(false);
                    setNewStaffName('');
                    setNewStaffEmail('');
                    setNewStaffPhone('');
                    setNewStaffRole('admin');
                },
            },
        );
    };

    return (
        <>
            <Head title="Users and Roles" />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <header className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Users and Roles
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Manage accounts, roles, and access.
                        </p>
                    </div>
                    <Button onClick={() => setCreateOpen(true)}>Create staff account</Button>
                </header>

                <Card className="gap-3 py-4">
                    <CardHeader>
                        <CardTitle className="text-base">Filters</CardTitle>
                    </CardHeader>
                    <CardContent className="flex flex-wrap items-end gap-3">
                        <div className="flex flex-col gap-1">
                            <span className="text-xs text-muted-foreground">Search</span>
                            <Input
                                value={search}
                                onChange={(event) => setSearch(event.target.value)}
                                placeholder="Name, email, or phone"
                                className="w-64"
                            />
                        </div>
                        <div className="flex flex-col gap-1">
                            <span className="text-xs text-muted-foreground">Role</span>
                            <Select value={role} onValueChange={setRole}>
                                <SelectTrigger className="w-40">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">All roles</SelectItem>
                                    <SelectItem value="admin">Admin</SelectItem>
                                    <SelectItem value="citizen">Citizen</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <Button onClick={applyFilters}>Apply</Button>
                    </CardContent>
                </Card>

                <Card className="gap-3 py-4">
                    <CardHeader>
                        <CardTitle className="text-base">Users</CardTitle>
                    </CardHeader>
                    <CardContent className="overflow-x-auto">
                        <table className="w-full min-w-[900px] text-sm">
                            <thead>
                                <tr className="text-left text-xs text-muted-foreground">
                                    <th className="py-2 pr-3 font-medium">User</th>
                                    <th className="py-2 pr-3 font-medium">Contact</th>
                                    <th className="py-2 pr-3 font-medium">Role</th>
                                    <th className="py-2 pr-3 font-medium">Status</th>
                                    <th className="py-2 pr-3 font-medium">Registered</th>
                                    <th className="py-2 font-medium">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                {users.data.length === 0 ? (
                                    <tr>
                                        <td colSpan={6} className="py-8 text-center text-muted-foreground">
                                            No users found
                                        </td>
                                    </tr>
                                ) : (
                                    users.data.map((user) => (
                                        <tr key={user.id} className="border-t border-border">
                                            <td className="py-3 pr-3 align-top">
                                                <div className="font-medium">{user.name}</div>
                                                <div className="text-xs text-muted-foreground">{user.email}</div>
                                            </td>
                                            <td className="py-3 pr-3 align-top">{user.phone ?? '—'}</td>
                                            <td className="py-3 pr-3 align-top capitalize">{user.role}</td>
                                            <td className="py-3 pr-3 align-top">
                                                <Badge variant={user.isActive ? 'default' : 'secondary'}>
                                                    {user.isActive ? 'Active' : 'Inactive'}
                                                </Badge>
                                            </td>
                                            <td className="py-3 pr-3 align-top">
                                                {user.createdAt
                                                    ? formatDateTime(
                                                          user.createdAt,
                                                      )
                                                    : '—'}
                                            </td>
                                            <td className="py-3 align-top">
                                                <div className="flex flex-wrap gap-2">
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        disabled={user.isSelf}
                                                        onClick={() => changeRole(user)}
                                                    >
                                                        Change role
                                                    </Button>
                                                    <Button
                                                        size="sm"
                                                        variant={user.isActive ? 'destructive' : 'default'}
                                                        disabled={user.isSelf}
                                                        onClick={() => toggleActive(user)}
                                                    >
                                                        {user.isActive ? 'Deactivate' : 'Activate'}
                                                    </Button>
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() => resetPassword(user)}
                                                    >
                                                        Reset password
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
                                {users.total === 0
                                    ? 'No users to show'
                                    : `Showing ${users.from ?? 0}–${users.to ?? 0} of ${users.total}`}
                            </span>

                            <div className="flex items-center gap-2">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={!users.prev_page_url}
                                    onClick={() => users.prev_page_url && router.get(users.prev_page_url, {}, { preserveScroll: true, preserveState: true })}
                                >
                                    Previous
                                </Button>
                                <span className="text-muted-foreground">
                                    Page {users.current_page} of {users.last_page}
                                </span>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={!users.next_page_url}
                                    onClick={() => users.next_page_url && router.get(users.next_page_url, {}, { preserveScroll: true, preserveState: true })}
                                >
                                    Next
                                </Button>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <Dialog open={roleTarget !== null} onOpenChange={(open) => !open && setRoleTarget(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Change role</DialogTitle>
                        <DialogDescription>
                            Change the role for {roleTarget?.name}.
                        </DialogDescription>
                    </DialogHeader>
                    <Select value={newRole} onValueChange={setNewRole}>
                        <SelectTrigger className="w-full">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="citizen">Citizen</SelectItem>
                            <SelectItem value="admin">Admin</SelectItem>
                        </SelectContent>
                    </Select>
                    <DialogFooter className="gap-2">
                        <DialogClose asChild>
                            <Button variant="secondary">Cancel</Button>
                        </DialogClose>
                        <Button onClick={confirmRole}>Confirm</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog open={createOpen} onOpenChange={setCreateOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Create staff account</DialogTitle>
                        <DialogDescription>
                            Creates an admin account with a temporary password.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="flex flex-col gap-3">
                        <Input
                            value={newStaffName}
                            onChange={(event) => setNewStaffName(event.target.value)}
                            placeholder="Full name"
                        />
                        <Input
                            value={newStaffEmail}
                            onChange={(event) => setNewStaffEmail(event.target.value)}
                            placeholder="Email"
                        />
                        <Input
                            value={newStaffPhone}
                            onChange={(event) => setNewStaffPhone(event.target.value)}
                            placeholder="Phone (optional)"
                        />
                        <Select value={newStaffRole} onValueChange={setNewStaffRole}>
                            <SelectTrigger className="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                                                    <SelectItem value="admin">Admin</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <DialogFooter className="gap-2">
                        <DialogClose asChild>
                            <Button variant="secondary">Cancel</Button>
                        </DialogClose>
                        <Button onClick={createStaff}>Create</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <TemporaryPasswordDialog
                value={temporaryPassword}
                onClose={() => setTemporaryPassword(null)}
            />
        </>
    );
}

UsersIndex.layout = (props: { currentTeam?: { slug: string } | null }) => ({
    breadcrumbs: [
        {
            title: 'TABUK RESQ',
            href: props.currentTeam ? `/${props.currentTeam.slug}` : '/',
        },
        {
            title: 'Users and Roles',
            href: props.currentTeam ? `/${props.currentTeam.slug}/users` : '/',
        },
    ],
});