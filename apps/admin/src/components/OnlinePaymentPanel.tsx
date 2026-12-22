import { useState } from 'react';
import { Check, Clock, Copy, ExternalLink, Link2, RefreshCw, XCircle } from 'lucide-react';
import { QRCodeSVG } from 'qrcode.react';
import type { SessionWithBill } from '@honeycake/shared';
import { Button, toast } from '@honeycake/shared/ui';

/**
 * Pembayaran Midtrans yang sedang menunggu. Pelanggan membayar di tab checkout atau dengan memindai QR;
 * pelunasan dideteksi halaman kasir (polling) maupun notifikasi Midtrans.
 */
export function OnlinePaymentPanel({
  session,
  checkError,
  starting,
  onCheck,
  onStart,
  onCancel,
}: {
  session: SessionWithBill;
  checkError: string | null;
  starting: boolean;
  onCheck: () => Promise<void>;
  onStart: () => void;
  onCancel: () => void;
}) {
  const [copied, setCopied] = useState(false);
  const [checking, setChecking] = useState(false);
  const payment = session.onlinePayment;
  const link = payment?.status === 'PENDING' ? payment.redirectUrl : null;

  const copy = async () => {
    if (!link) return;
    try {
      await navigator.clipboard.writeText(link);
      setCopied(true);
      setTimeout(() => setCopied(false), 1500);
    } catch {
      toast.error('Gagal menyalin. Salin link secara manual.');
    }
  };

  const check = async () => {
    setChecking(true);
    await onCheck();
    setChecking(false);
  };

  return (
    <div className="space-y-4">
      <div role="status" className="flex items-start gap-3 rounded-xl bg-honey-soft p-4 text-sm text-wood-dark">
        <Clock className="mt-0.5 size-4 shrink-0" />
        Menunggu pembayaran online. Status diperiksa otomatis dan sesi tertutup begitu Midtrans mengonfirmasi pelunasan.
      </div>

      {link ? (
        <div className="space-y-3 rounded-xl border border-beige p-4">
          <p className="text-sm font-semibold text-wood-dark">Link pembayaran pelanggan</p>
          <p className="text-xs text-ink-soft">Minta pelanggan memindai QR ini, atau lanjutkan di tab checkout Midtrans.</p>
          <div className="flex justify-center rounded-xl border border-sand bg-white p-3">
            <QRCodeSVG value={link} size={176} fgColor="#35251b" level="M" marginSize={1} />
          </div>
          <div className="flex items-center gap-2 rounded-xl bg-cream-deep p-1.5 pl-3">
            <code className="min-w-0 flex-1 truncate text-xs text-ink-soft">{link}</code>
            <Button size="sm" variant="secondary" onClick={copy} icon={copied ? <Check className="size-4" /> : <Copy className="size-4" />}>
              {copied ? 'Tersalin' : 'Salin'}
            </Button>
          </div>
          <a
            href={link}
            target="_blank"
            rel="noreferrer"
            className="inline-flex items-center gap-1.5 text-sm font-medium text-olive hover:underline"
          >
            <ExternalLink className="size-4" /> Buka checkout Midtrans
          </a>
          {payment?.providerOrderId && (
            <p className="text-xs text-ink-faint">
              Order ID Midtrans: <span className="font-mono">{payment.providerOrderId}</span>
            </p>
          )}
        </div>
      ) : (
        <div className="space-y-3 rounded-xl border border-beige p-4">
          <p className="text-sm text-ink-soft">Link pembayaran sedang disiapkan. Bila tidak muncul dalam 30 detik, buat ulang.</p>
          <Button variant="secondary" block icon={<Link2 className="size-4" />} loading={starting} onClick={onStart}>
            Buat ulang link
          </Button>
        </div>
      )}

      {checkError && <p role="alert" className="text-xs text-terracotta">{checkError}</p>}
      <Button variant="secondary" block icon={<RefreshCw className="size-4" />} loading={checking} onClick={check}>
        Periksa status
      </Button>
      {payment?.startedByStaff && (
        <Button variant="danger" block icon={<XCircle className="size-4" />} onClick={onCancel}>
          Batalkan pembayaran online
        </Button>
      )}
    </div>
  );
}
