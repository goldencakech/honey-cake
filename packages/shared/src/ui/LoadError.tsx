import { RefreshCw, WifiOff } from 'lucide-react';
import { errorMessage } from '../api';
import { Button } from './Button';
import { EmptyState } from './EmptyState';

/** Data gagal dimuat (API mati atau tidak ada internet). Bedakan dari EmptyState biasa: datanya bukan kosong. */
export function LoadError({
  title,
  error,
  retrying,
  onRetry,
}: {
  title: string;
  /** null saat perangkat offline: permintaan ditahan, belum ada error dari server. */
  error: unknown;
  retrying: boolean;
  onRetry: () => void;
}) {
  return (
    <div role="alert">
      <EmptyState
        icon={<WifiOff className="size-6" />}
        title={title}
        description={`${error ? errorMessage(error) : 'Tidak ada koneksi internet.'} Coba lagi sebentar.`}
        action={
          <Button variant="secondary" icon={<RefreshCw className="size-4" />} loading={retrying} onClick={onRetry}>
            Coba lagi
          </Button>
        }
      />
    </div>
  );
}
