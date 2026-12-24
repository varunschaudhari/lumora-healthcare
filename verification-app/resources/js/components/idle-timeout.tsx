import { router, useHttp, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { logout } from '@/routes';
import { keepAlive } from '@/routes/session';

/**
 * Mirrors the server's idle timeout (SESSION_LIFETIME). The timer restarts
 * on every request to the server. A warning appears near the end, and just
 * before the server would expire the session, the app signs out cleanly so
 * the sign-out is recorded as an idle timeout.
 */
export function IdleTimeout() {
    const { session } = usePage().props;
    const { submit } = useHttp();
    const lastActivity = useRef(Date.now());
    const [secondsLeft, setSecondsLeft] = useState<number | null>(null);

    const idleMs = session.idleMinutes * 60_000;
    const warnMs = idleMs - session.warningMinutes * 60_000;
    // Leave a margin so the sign-out request reaches the server while the session is still valid.
    const signOutMs = idleMs - 20_000;

    const restart = useCallback(() => {
        lastActivity.current = Date.now();
        setSecondsLeft(null);
    }, []);

    useEffect(() => router.on('finish', restart), [restart]);

    useEffect(() => {
        const timer = window.setInterval(() => {
            const idle = Date.now() - lastActivity.current;

            if (idle >= signOutMs) {
                window.clearInterval(timer);
                router.post(logout().url, { reason: 'idle' });

                return;
            }

            if (idle >= warnMs) {
                setSecondsLeft(
                    Math.max(0, Math.round((signOutMs - idle) / 1000)),
                );
            }
        }, 1000);

        return () => window.clearInterval(timer);
    }, [signOutMs, warnMs]);

    const staySignedIn = async () => {
        try {
            await submit(keepAlive());
            restart();
        } catch {
            window.location.reload();
        }
    };

    const minutes = Math.floor((secondsLeft ?? 0) / 60);
    const seconds = String((secondsLeft ?? 0) % 60).padStart(2, '0');

    return (
        <Dialog open={secondsLeft !== null}>
            <DialogContent
                className="sm:max-w-md"
                onEscapeKeyDown={(event) => event.preventDefault()}
                onPointerDownOutside={(event) => event.preventDefault()}
            >
                <DialogHeader>
                    <DialogTitle>Are you still there?</DialogTitle>
                    <DialogDescription>
                        For security, you&rsquo;ll be signed out in{' '}
                        <strong className="text-foreground tabular-nums">
                            {minutes}:{seconds}
                        </strong>{' '}
                        because there has been no activity. Unsaved changes on
                        this page would be lost.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter className="gap-2">
                    <Button
                        variant="outline"
                        onClick={() =>
                            router.post(logout().url, { reason: 'idle' })
                        }
                    >
                        Sign out now
                    </Button>
                    <Button onClick={staySignedIn}>Stay signed in</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
