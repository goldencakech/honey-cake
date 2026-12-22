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
  /** null saat sedang mencoba lagi, atau saat perangkat offline (permintaan ditahan). */
  error: unknown;
  retrying: boolean;
  onRetry: () => void;
}) {
  const description = error
    ? `${errorMessage(error)} Coba lagi sebentar.`
    : retrying
      ? 'Sedang menghubungi server…'
      : 'Tidak ada koneksi internet. Coba lagi sebentar.';

  return (
    <div role="alert">
      <EmptyState
        icon={<WifiOff className="size-6" />}
        title={title}
        description={description}
        action={
          <Button variant="secondary" icon={<RefreshCw className="size-4" />} loading={retrying} onClick={onRetry}>
            Coba lagi
          </Button>
        }
      />
    </div>
  );
}
