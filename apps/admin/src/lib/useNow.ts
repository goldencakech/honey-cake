import { useEffect, useState } from 'react';

/** Waktu sekarang yang diperbarui berkala (untuk "5 mnt lalu", sisa waktu sesi). */
export function useNow(interval = 30_000): number {
  const [now, setNow] = useState(() => Date.now());
  useEffect(() => {
    const id = setInterval(() => setNow(Date.now()), interval);
    return () => clearInterval(id);
  }, [interval]);
  return now;
}
