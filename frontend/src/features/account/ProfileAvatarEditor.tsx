import { useEffect, useRef, useState } from 'react';
import { Pencil, RotateCcw, Trash2, Upload } from 'lucide-react';
import { toast } from 'sonner';
import { Alert } from '@/components/ui/alert';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { getApiValidationErrors, getSafeErrorMessage } from '@/features/auth/auth-validation';
import { accountApi } from '@/services/api/accountApi';
import type { ApiUser } from '@/services/api/contracts';

const MAX_BYTES = 5 * 1024 * 1024;
const ALLOWED = ['image/jpeg', 'image/png', 'image/webp'];
const AVATAR_SIZE = 512;
const DEFAULT_CROP = { zoom: 100, rotation: 0, horizontal: 0, vertical: 0 };

const cropControls = [
  { key: 'zoom', label: 'Zoom', min: 100, max: 300, suffix: '%' },
  { key: 'rotation', label: 'Rotation', min: -180, max: 180, suffix: '°' },
  { key: 'horizontal', label: 'Horizontal position', min: -100, max: 100, suffix: '%' },
  { key: 'vertical', label: 'Vertical position', min: -100, max: 100, suffix: '%' },
] as const;

function initials(name: string): string {
  return name
    .trim()
    .split(/\s+/)
    .slice(0, 2)
    .map((part) => part.charAt(0))
    .join('')
    .toUpperCase();
}

function drawCrop(canvas: HTMLCanvasElement, image: HTMLImageElement, crop: typeof DEFAULT_CROP): boolean {
  const context = canvas.getContext('2d');
  if (!context) {
    return false;
  }

  const angle = crop.rotation * Math.PI / 180;
  // The square's extent along either image axis grows as the image rotates.
  const extent = AVATAR_SIZE * (Math.abs(Math.cos(angle)) + Math.abs(Math.sin(angle)));
  const scale = extent / Math.min(image.naturalWidth, image.naturalHeight) * crop.zoom / 100;
  const width = image.naturalWidth * scale;
  const height = image.naturalHeight * scale;
  const x = (width - extent) * crop.horizontal / 200;
  const y = (height - extent) * crop.vertical / 200;

  context.clearRect(0, 0, AVATAR_SIZE, AVATAR_SIZE);
  context.save();
  context.translate(AVATAR_SIZE / 2, AVATAR_SIZE / 2);
  context.rotate(angle);
  context.drawImage(image, x - width / 2, y - height / 2, width, height);
  context.restore();
  return true;
}

export function ProfileAvatarEditor({ user, onChanged }: { user: ApiUser; onChanged: (user: ApiUser) => void }) {
  const canvasRef = useRef<HTMLCanvasElement>(null);
  const [preview, setPreview] = useState<string | null>(null);
  const [editing, setEditing] = useState(false);
  const [image, setImage] = useState<HTMLImageElement | null>(null);
  const [crop, setCrop] = useState(DEFAULT_CROP);
  const [pending, setPending] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const source = preview ?? user.avatar_url;

  useEffect(() => () => {
    if (preview) {
      URL.revokeObjectURL(preview);
    }
  }, [preview]);

  useEffect(() => {
    if (editing && image && canvasRef.current) {
      drawCrop(canvasRef.current, image, crop);
    }
  }, [editing, image, crop]);

  function startEditing() {
    setImage(null);
    setCrop(DEFAULT_CROP);
    setError(null);
    setEditing(true);
  }

  function closeEditor() {
    setEditing(false);
    setPreview(null);
    setImage(null);
    setError(null);
  }

  function choose(selected: File | undefined) {
    if (!selected) {
      return;
    }
    if (!ALLOWED.includes(selected.type) || selected.size > MAX_BYTES) {
      setError('Choose a JPEG, PNG, or WebP image up to 5 MB.');
      return;
    }
    setPreview(URL.createObjectURL(selected));
    startEditing();
  }

  function pictureError(caught: unknown) {
    const fieldErrors = getApiValidationErrors(caught);
    setError(Object.values(fieldErrors).join(' ') || getSafeErrorMessage(caught));
  }

  async function upload() {
    const canvas = canvasRef.current;
    if (!canvas || !image || pending) {
      return;
    }

    setPending(true);
    setError(null);
    try {
      if (!drawCrop(canvas, image, crop)) {
        throw new Error('Image editing is unavailable in this browser.');
      }
      const cropped = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, 'image/png'));
      if (!cropped) {
        throw new Error('Could not prepare the profile picture.');
      }
      const updated = await accountApi.uploadAvatar(cropped);
      onChanged(updated);
      closeEditor();
      toast.success('Profile picture updated.');
    } catch (caught) {
      pictureError(caught);
    } finally {
      setPending(false);
    }
  }

  async function remove() {
    setPending(true);
    setError(null);
    try {
      const updated = await accountApi.removeAvatar();
      onChanged(updated);
      toast.success('Profile picture removed.');
    } catch (caught) {
      pictureError(caught);
    } finally {
      setPending(false);
    }
  }

  return (
    <div className="space-y-4">
      {error ? <Alert variant="destructive">{error}</Alert> : null}
      {editing && source ? (
        <div className="space-y-4">
          <img
            key={source}
            alt=""
            className="hidden"
            crossOrigin="anonymous"
            src={source}
            onLoad={(event) => {
              const loaded = event.currentTarget;
              if (Math.min(loaded.naturalWidth, loaded.naturalHeight) < 64 ||
                  Math.max(loaded.naturalWidth, loaded.naturalHeight) > 6000) {
                setError('Choose an image between 64 and 6000 pixels on each side.');
                return;
              }
              setImage(loaded);
            }}
            onError={() => setError('Could not load this picture. Choose the original file and try again.')}
          />
          <canvas
            ref={canvasRef}
            aria-label="Cropped profile picture preview"
            className="mx-auto block aspect-square w-48 max-w-full rounded-full border bg-muted sm:w-56"
            height={AVATAR_SIZE}
            role="img"
            width={AVATAR_SIZE}
          />
          <div className="grid gap-3 sm:grid-cols-2">
            {cropControls.map(({ key, label, min, max, suffix }) => (
              <label className="grid gap-1.5 text-sm" key={key}>
                <span className="flex justify-between gap-2">
                  {label}
                  <span aria-hidden="true" className="tabular-nums text-muted-foreground">{crop[key]}{suffix}</span>
                </span>
                <input
                  aria-valuetext={`${crop[key]}${suffix}`}
                  className="w-full accent-primary"
                  disabled={!image || pending}
                  max={max}
                  min={min}
                  type="range"
                  value={crop[key]}
                  onChange={(event) => setCrop({ ...crop, [key]: event.currentTarget.valueAsNumber })}
                />
              </label>
            ))}
          </div>
          <div className="flex flex-wrap gap-2">
            <Button disabled={!image || pending} loading={pending} onClick={() => void upload()} size="sm">
              <Upload aria-hidden="true" className="size-4" /> Save picture
            </Button>
            <Button disabled={!image || pending} onClick={() => setCrop(DEFAULT_CROP)} size="sm" variant="outline">
              <RotateCcw aria-hidden="true" className="size-4" /> Reset
            </Button>
            <Button disabled={pending} onClick={closeEditor} size="sm" variant="outline">Cancel</Button>
          </div>
        </div>
      ) : (
        <div className="flex flex-wrap items-center gap-5">
          <Avatar className="size-20 text-lg">
            {user.avatar_url ? <AvatarImage alt="" src={user.avatar_url} /> : null}
            <AvatarFallback>{initials(user.name)}</AvatarFallback>
          </Avatar>
          <div className="min-w-0 flex-1 space-y-3">
            <input
              accept={ALLOWED.join(',')}
              aria-label="Choose a profile picture"
              className="block w-full cursor-pointer rounded-md border border-input bg-background text-sm file:mr-3 file:border-0 file:bg-secondary file:px-3 file:py-2 file:text-sm file:font-medium hover:file:bg-secondary/80"
              disabled={pending}
              type="file"
              onChange={(event) => {
                choose(event.currentTarget.files?.[0]);
                event.currentTarget.value = '';
              }}
            />
            <p className="text-xs leading-5 text-muted-foreground">JPEG, PNG, or WebP up to 5 MB.</p>
            {user.avatar_url ? (
              <div className="flex flex-wrap gap-2">
                <Button disabled={pending} onClick={startEditing} size="sm" variant="outline">
                  <Pencil aria-hidden="true" className="size-4" /> Edit picture
                </Button>
                <Button disabled={pending} onClick={() => void remove()} size="sm" variant="outline">
                  <Trash2 aria-hidden="true" className="size-4" /> Remove
                </Button>
              </div>
            ) : null}
          </div>
        </div>
      )}
    </div>
  );
}
