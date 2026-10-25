import type { ReactNode } from 'react';
import {
  ORDER_STATUS_LABEL,
  ORDER_STATUS_TONE,
  SESSION_STATUS_LABEL,
  SESSION_STATUS_TONE,
  type Tone,
} from '../constants';
import type { OrderStatus, SessionStatus } from '../types';
import { cn } from './cn';

const tones: Record<Tone, string> = {
  olive: 'bg-olive-soft text-olive-dark',
  honey: 'bg-honey-soft text-wood-dark',
  wood: 'bg-beige text-wood-dark',
  terracotta: 'bg-terracotta-soft text-terracotta',
  neutral: 'bg-cream-deep text-ink-soft',
};

const dots: Record<Tone, string> = {
  olive: 'bg-olive',
  honey: 'bg-honey',
  wood: 'bg-wood-light',
  terracotta: 'bg-terracotta',
  neutral: 'bg-ink-faint',
};

export function Badge({
  tone = 'neutral',
  dot,
  className,
  children,
}: {
  tone?: Tone;
  dot?: boolean;
  className?: string;
  children: ReactNode;
}) {
  return (
    <span
      className={cn(
        'inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-medium',
        tones[tone],
        className,
      )}
    >
      {dot && <span className={cn('size-1.5 rounded-full', dots[tone])} />}
      {children}
    </span>
  );
}

export function OrderStatusBadge({ status, className }: { status: OrderStatus; className?: string }) {
  return (
    <Badge tone={ORDER_STATUS_TONE[status]} dot className={className}>
      {ORDER_STATUS_LABEL[status]}
    </Badge>
  );
}

export function SessionStatusBadge({ status, className }: { status: SessionStatus; className?: string }) {
  return (
    <Badge tone={SESSION_STATUS_TONE[status]} dot className={className}>
      {SESSION_STATUS_LABEL[status]}
    </Badge>
  );
}
