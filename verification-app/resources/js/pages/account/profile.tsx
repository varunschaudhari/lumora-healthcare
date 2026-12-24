import { Form, Head, usePage } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { edit, update } from '@/routes/account/profile';

export default function Profile() {
    const { auth } = usePage().props;

    return (
        <>
            <Head title="My profile" />

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Profile"
                    description="Your name as it appears on verifications and in reports."
                />

                <Form
                    {...update.form()}
                    options={{ preserveScroll: true }}
                    className="space-y-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="name">Name</Label>
                                <Input
                                    id="name"
                                    defaultValue={auth.user.name}
                                    name="name"
                                    required
                                    autoComplete="name"
                                    className="h-11"
                                />
                                <InputError message={errors.name} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="email">Email address</Label>
                                <Input
                                    id="email"
                                    type="email"
                                    value={auth.user.email}
                                    readOnly
                                    aria-describedby="email-help"
                                    className="h-11 bg-muted"
                                />
                                <p
                                    id="email-help"
                                    className="text-xs text-muted-foreground"
                                >
                                    Only an admin can change your email address.
                                </p>
                            </div>

                            <div className="grid gap-1 text-sm">
                                <span className="font-semibold">Role</span>
                                <span className="text-muted-foreground">
                                    {auth.user.roleLabel}
                                </span>
                            </div>

                            <Button disabled={processing}>Save</Button>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

Profile.layout = {
    breadcrumbs: [{ title: 'My account', href: edit() }],
};
