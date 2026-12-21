import { useState } from 'react';
import { RecordList } from './RecordList';
import { FileReview } from './FileReview';
import { RecordEmpty } from './RecordEmpty';
import type { Props } from './types';
export function FilesView({
    files,
    access,
    url,
    current,
    filter,
}: Pick<Props, 'files' | 'access'> & {
    url: string;
    current: string | null;
    filter: string | null;
}) {
    const [search, setSearch] = useState('');
    const filtered = filter === 'pending';
    const records = filtered
        ? files.filter((f) => f.status === 'Pending')
        : files;
    const selected = current ?? records[0]?.id;
    const file = files.find((f) => f.id === selected);
    const path = url + '?view=files';
    return (
        <div className="cp-columns">
            <RecordList
                fileView
                filtered={filtered}
                path={path}
                records={records}
                search={search}
                setSearch={setSearch}
                filter={filter}
                selected={selected}
            />
            {file ? (
                <FileReview
                    key={file.id}
                    file={file}
                    canApprove={access.canApprove}
                    url={url}
                />
            ) : (
                <RecordEmpty
                    current={current}
                    filtered={filtered}
                    fileView
                    path={path}
                />
            )}
        </div>
    );
}
