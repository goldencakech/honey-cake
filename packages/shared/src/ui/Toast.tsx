import { create } from 'zustand';
import { CheckCircle2, AlertCircle, Info, X } from 'lucide-react';
import { cn } from './cn';

type ToastKind = 'success' | 'error' | 'info';

interface ToastItem {
  id: number;
  kind: ToastKind;
  message: string;
}

interface ToastState {
  toasts: ToastItem[];
  push: (kind: ToastKind, message: string) => void;
  dismiss: (id: number) => void;
}

let nextId = 1;

export const useToastStore = create<ToastState>((set, get) => ({
  toasts: [],
  push: (kind, message) => {
    const id = nextId++;
    set({ toasts: [...get().toasts.slice(-2), { id, kind, message }] });
    setTimeout(() => get().dismiss(id), kind === 'error' ? 5000 : 3200);
  },
  dismiss: (id) => set({ toasts: get().toasts.filter((t) => t.id !== id) }),
}));

export const toast = {
  success: (message: string) => useToastStore.getState().push('success', message),
  error: (message: string) => useToastStore.getState().push('error', message),
  info: (message: string) => useToastStore.getState().push('info', message),
};

const icons = { success: CheckCircle2, error: AlertCircle, info: Info };
const tones = {
  success: 'text-olive',
  error: 'text-terracotta',
  info: 'text-honey',
};

export function Toaster({ position = 'top' }: { position?: 'top' | 'bottom' }) {
  const { toasts, dismiss } = useToastStore();

  return (
    <div
      aria-live="polite"
      className={cn(
        'pointer-events-none fixed inset-x-0 z-[60] flex flex-col items-center gap-2 px-4',
        position === 'top' ? 'top-4' : 'bottom-24',
      )}
    >
      {toasts.map((t) => {
        const Icon = icons[t.kind];
        return (
          <div
            key={t.id}
            role="status"
            className="pointer-events-auto flex w-full max-w-sm animate-slide-up items-start gap-3 rounded-2xl border border-sand/80 bg-paper px-4 py-3 shadow-lift"
          >
            <Icon className={cn('mt-0.5 size-5 shrink-0', tones[t.kind])} />
            <p className="flex-1 text-sm text-ink">{t.message}</p>
            <button onClick={() => dismiss(t.id)} className="text-ink-faint hover:text-ink" aria-label="Tutup notifikasi">
              <X className="size-4" />
            </button>
          </div>
        );
      })}
    </div>
  );
}
