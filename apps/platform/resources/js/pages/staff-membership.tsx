import { Head, Link, useForm } from '@inertiajs/react';

type Props = {
    department: string;
    revision: number;
    status: 'invited' | 'active';
    passkey: boolean;
};

export default function Membership({
    department,
    revision,
    status,
    passkey,
}: Props) {
    const form = useForm({ revision });

    return (
        <>
            <Head title="Staff membership" />
            <main className="mx-auto my-8 grid max-w-lg gap-4 rounded-xl border p-6">
                <h1 className="text-xl font-bold">KMJ TECHNO · {department}</h1>
                {status === 'active' ? (
                    <>
                        <p>Your staff membership is active.</p>
                        <Link
                            className="rounded-lg border px-4 py-2 text-center font-semibold"
                            href="/staff/payslips/workspace"
                        >
                            My published payslips
                        </Link>
                        <Link
                            className="rounded-lg border px-4 py-2 text-center text-sm font-semibold"
                            href="/staff/workforce"
                        >
                            My attendance and leave
                        </Link>
                        <Link
                            className="text-sm underline"
                            href="/staff/support-cases"
                        >
                            My support cases
                        </Link>
                    </>
                ) : passkey ? (
                    <>
                        <p>
                            You have an internal staff invitation. Mailbox
                            access and billing permissions are separate.
                        </p>
                        <button
                            className="rounded-lg bg-red-600 px-4 py-2 text-white disabled:opacity-50"
                            disabled={form.processing}
                            onClick={() => form.post('/staff/membership')}
                        >
                            Accept invitation
                        </button>
                    </>
                ) : (
                    <p>
                        Register a passkey in security settings to accept this
                        invitation.
                    </p>
                )}
            </main>
        </>
    );
}
