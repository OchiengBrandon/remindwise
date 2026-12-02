import { ChangelogView } from '@/components/system/changelog-view';

export default function Changelog({ html }: { html: string }) {
    return <ChangelogView html={html} />;
}
