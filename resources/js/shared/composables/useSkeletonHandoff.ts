import { onBeforeUnmount } from 'vue';
import type { ShallowRef } from 'vue';

const handoffDuration = 420;

interface Surroundings {
  bounds: DOMRect;
  surface: string;
}

function isTransparent(color: string): boolean {
  return color === '' || color === 'transparent' || /[,/]\s*0\)$/.test(color);
}

function surroundingsOf(element: HTMLElement): Surroundings {
  let { left, top, right, bottom } = element.getBoundingClientRect();
  let surface = '';

  for (let parent = element.parentElement; parent; parent = parent.parentElement) {
    const style = getComputedStyle(parent);

    if (surface === '' && !isTransparent(style.backgroundColor)) {
      surface = style.backgroundColor;
    }

    if (style.overflow !== 'visible') {
      const clip = parent.getBoundingClientRect();

      left = Math.max(left, clip.left);
      top = Math.max(top, clip.top);
      right = Math.min(right, clip.right);
      bottom = Math.min(bottom, clip.bottom);
    }
  }

  return { bounds: new DOMRect(left, top, right - left, bottom - top), surface: surface || 'Canvas' };
}

export function useSkeletonHandoff(skeleton: Readonly<ShallowRef<HTMLElement | null>>): void {
  const path = typeof window === 'undefined' ? '' : window.location.pathname;

  onBeforeUnmount(() => {
    const element = skeleton.value;

    if (
      !element ||
      typeof element.animate !== 'function' ||
      window.location.pathname !== path ||
      window.matchMedia('(prefers-reduced-motion: reduce)').matches ||
      element.closest('[data-state="closed"]')
    ) {
      return;
    }

    const { bounds, surface } = surroundingsOf(element);

    if (bounds.width <= 0 || bounds.height <= 0 || bounds.bottom <= 0 || bounds.top >= window.innerHeight) {
      return;
    }

    const style = getComputedStyle(element);
    const veil = document.createElement('div');

    veil.setAttribute('aria-hidden', 'true');
    veil.dataset.slot = 'skeleton-handoff';
    veil.className = 'pointer-events-none fixed z-50';
    veil.style.left = `${bounds.left}px`;
    veil.style.top = `${bounds.top}px`;
    veil.style.width = `${bounds.width}px`;
    veil.style.height = `${bounds.height}px`;
    veil.style.borderRadius = style.borderRadius;
    veil.style.backgroundColor = surface;
    veil.style.backgroundImage = `linear-gradient(${style.backgroundColor}, ${style.backgroundColor})`;
    document.body.append(veil);

    const animation = veil.animate(
      [
        { opacity: 1, filter: 'blur(0)' },
        { opacity: 0, filter: 'blur(6px)' },
      ],
      { duration: handoffDuration, easing: 'cubic-bezier(0.4, 0, 0.2, 1)', fill: 'forwards' },
    );

    animation.onfinish = () => veil.remove();
    animation.oncancel = () => veil.remove();
  });
}
