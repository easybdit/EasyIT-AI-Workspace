import { Brain, Code2, Eye, FileSearch, Languages, Sparkles, Zap } from 'lucide-vue-next';

// Badge icon, label and colours for friendly model names.
export const badgeInfo = {
    fast: [Zap, 'Fast', 'text-amber-700 bg-amber-50 dark:text-amber-300 dark:bg-amber-950/50'],
    smart: [Sparkles, 'Smart', 'text-violet-700 bg-violet-50 dark:text-violet-300 dark:bg-violet-950/50'],
    bangla: [Languages, 'Bangla', 'text-emerald-700 bg-emerald-50 dark:text-emerald-300 dark:bg-emerald-950/50'],
    vision: [Eye, 'Pictures', 'text-sky-700 bg-sky-50 dark:text-sky-300 dark:bg-sky-950/50'],
    code: [Code2, 'Code', 'text-slate-700 bg-slate-100 dark:text-slate-300 dark:bg-slate-800'],
    thinking: [Brain, 'Thinking', 'text-pink-700 bg-pink-50 dark:text-pink-300 dark:bg-pink-950/50'],
    files: [FileSearch, 'File search', 'text-slate-700 bg-slate-100 dark:text-slate-300 dark:bg-slate-800'],
};
