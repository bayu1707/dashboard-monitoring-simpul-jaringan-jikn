import L from 'leaflet';

/** Sesuaikan kartu dengan ruang layar tanpa memindahkan peta atau marker. */
export function positionInstansiPopup(
  popup: L.Popup,
  marker: L.Marker,
  map: L.Map,
) {
  const element = popup.getElement();
  const pin = marker.getElement()?.getBoundingClientRect();
  if (!element || !pin) return;
  const canvas = map.getContainer().getBoundingClientRect();
  const stage = map.getContainer().parentElement;
  const toolbar = stage?.querySelector('.map-toolbar')?.getBoundingClientRect();
  const navigation = stage?.querySelector('.map-navigation')?.getBoundingClientRect();
  const footer = stage?.querySelector('.map-footer')?.getBoundingClientRect();
  const margin = 12;
  const leftEdge = canvas.left + margin;
  const rightEdge = canvas.right - margin;
  const topEdge = Math.max(canvas.top + margin, (toolbar?.bottom ?? canvas.top) + margin);
  const bottomEdge = canvas.bottom - margin;
  const clamp = (value: number, min: number, max: number) => Math.max(min, Math.min(max, value));
  const overlaps = (left: number, width: number, rect: DOMRect | undefined) =>
    !!rect && left < rect.right + margin && left + width > rect.left - margin;
  const verticalSpace = (left: number, width: number) => ({
    top: overlaps(left, width, navigation) ? Math.max(topEdge, navigation!.bottom + margin) : topEdge,
    bottom: overlaps(left, width, footer) ? Math.min(bottomEdge, footer!.top - margin) : bottomEdge,
  });
  // Batasi konten pada jendela pendek; Leaflet menyediakan scroll di dalam kartu.
  popup.options.maxHeight = Math.max(32, Math.floor(bottomEdge - topEdge - 14));
  popup.update();
  const wrapper = element.querySelector('.leaflet-popup-content-wrapper');
  if (!wrapper) return;
  const card = wrapper.getBoundingClientRect();
  const centerX = pin.left + pin.width / 2;
  const centerY = pin.top + pin.height / 2;
  const centeredLeft = clamp(centerX - card.width / 2, leftEdge, rightEdge - card.width);
  const centeredSpace = verticalSpace(centeredLeft, card.width);
  const verticalHeight = card.height + 10;
  let placement: 'top' | 'bottom' | 'right' | 'left';
  let left = centeredLeft;
  let top: number;

  if (pin.top - verticalHeight >= centeredSpace.top) {
    placement = 'top';
    top = pin.top - verticalHeight;
  } else if (pin.bottom + verticalHeight <= centeredSpace.bottom) {
    placement = 'bottom';
    top = pin.bottom;
  } else {
    const sideWidth = card.width + 10;
    const rightFits = pin.right + sideWidth <= rightEdge;
    const leftFits = pin.left - sideWidth >= leftEdge;
    if (rightFits || leftFits) {
      placement = rightFits ? 'right' : 'left';
      left = placement === 'right' ? pin.right : pin.left - sideWidth;
      const space = verticalSpace(left, sideWidth);
      popup.options.maxHeight = Math.max(32, Math.floor(space.bottom - space.top - 2));
      popup.update();
      top = clamp(centerY - wrapper.getBoundingClientRect().height / 2, space.top,
        space.bottom - wrapper.getBoundingClientRect().height);
    } else {
      // Ruang horizontal sangat sempit: kartu tetap bisa dibaca lewat scroll.
      const above = pin.top - centeredSpace.top;
      const below = centeredSpace.bottom - pin.bottom;
      placement = above >= below ? 'top' : 'bottom';
      popup.options.maxHeight = Math.max(32, Math.floor(Math.max(above, below) - 12));
      popup.update();
      top = placement === 'top' ? pin.top - wrapper.getBoundingClientRect().height - 10 : pin.bottom;
    }
  }

  element.dataset.popupPlacement = placement;
  element.style.setProperty('--instansi-tip-x', `${centerX - left}px`);
  element.style.setProperty('--instansi-tip-y', `${centerY - top}px`);
  // Koreksi hanya offset kartu melalui API publik; posisi geografis tidak diubah.
  popup.update();
  const current = element.getBoundingClientRect();
  popup.options.offset = L.point(popup.options.offset ?? [0, 0])
    .add([left - current.left, top - current.top]);
  popup.update();
}
