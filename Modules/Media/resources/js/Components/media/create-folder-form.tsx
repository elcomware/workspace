import { useForm } from '@inertiajs/react';
import { FolderPlus } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { store } from '@/routes/media';

type Props = { libraryId: number; parentId: number | null };

export function CreateFolderForm({ libraryId, parentId }: Props) {
    const form = useForm({ name: '', parent_id: parentId });
    const error = form.errors.name ?? form.errors.parent_id;
    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                form.post(store.url(libraryId), { preserveState: 'errors' });
            }}
            className="grid gap-2"
        >
            <Label htmlFor="folder-name">New folder</Label>
            <div className="flex flex-wrap gap-2">
                <Input
                    name="name"
                    id="folder-name"
                    value={form.data.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                    className="min-w-40 flex-1 bg-background"
                    placeholder="Folder name"
                    maxLength={180}
                    required
                    aria-invalid={!!error}
                    aria-describedby={error ? 'name-error' : undefined}
                />
                <Button
                    type="submit"
                    disabled={form.processing || !form.data.name.trim()}
                >
                    <FolderPlus aria-hidden />{' '}
                    {form.processing ? 'Creating…' : 'Create and open'}
                </Button>
            </div>
            {error && (
                <p
                    id="name-error"
                    role="alert"
                    className="text-sm text-destructive"
                >
                    {error}
                </p>
            )}
        </form>
    );
}
