import { msg } from '@/lib/i18n';
import {
    BookOpen,
    BookOpenCheck,
    GraduationCap,
    Layers3,
    LibraryBig,
} from 'lucide-react';
import type { Kind } from './types';

export const kindLabels = {
    programme: msg('Programme'),
    course: msg('Course'),
    module: msg('Module'),
    unit: msg('Unit'),
    lesson: msg('Lesson'),
};
export const kindIcons = {
    programme: GraduationCap,
    course: BookOpen,
    module: Layers3,
    unit: LibraryBig,
    lesson: BookOpenCheck,
};
export const stateLabels: Record<string, ReturnType<typeof msg>> = {
    draft: msg('Draft'),
    reviewed: msg('Reviewed'),
    needs_review: msg('Needs review'),
    missing: msg('Missing translation'),
};
export const childKind: Partial<Record<Kind, Kind>> = {
    programme: 'course',
    course: 'module',
    module: 'unit',
    unit: 'lesson',
};
