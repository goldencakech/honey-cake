import { useEffect, useRef, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { useQueryClient } from '@tanstack/react-query';
import { ApiError, errorMessage, type CustomerSession } from '@honeycake/shared';
import { LogoMark, Spinner } from '@honeycake/shared/ui';
import { api } from '../lib/api';
import { useSessionStore } from '../stores/session';

interface EnterResponse {
  accessToken: string;
  session: CustomerSession;
}

/** Gerbang QR: tukar token QR -> JWT customer, hapus token dari URL. */
export function GatePage() {
  const { token } = useParams();
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const setAuth = useSessionStore((s) => s.setAuth);
  const end = useSessionStore((s) => s.end);
  const [message, setMessage] = useState('Menyiapkan meja Anda…');
  const started = useRef(false);

  useEffect(() => {
    if (started.current) return;
    started.current = true;

    // Token tidak dibiarkan tinggal di riwayat/URL.
    window.history.replaceState(null, '', '/');

    if (!token) {
      end('invalid');
      navigate('/closed', { replace: true });
      return;
    }

    api
      .post<EnterResponse>('/sessions/enter', { token })
      .then((data) => {
        queryClient.clear();
        setAuth(data.accessToken, data.session);
        navigate('/menu', { replace: true });
      })
      .catch((error) => {
        setMessage(errorMessage(error));
        end(error instanceof ApiError && error.code === 'SESSION_EXPIRED' ? 'expired' : 'invalid');
        navigate('/closed', { replace: true });
      });
  }, [token, navigate, setAuth, end, queryClient]);

  return (
    <div className="flex min-h-dvh flex-col items-center justify-center gap-5 bg-cream px-8 text-center">
      <LogoMark className="size-14 animate-pulse" />
      <div className="flex items-center gap-2 text-ink-soft">
        <Spinner className="size-4 text-wood" />
        <span className="text-sm">{message}</span>
      </div>
    </div>
  );
}
