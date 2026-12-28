import { PageHeading, ServerContentBlock, Spinner, useServerPermission } from '@pterodactyl/sdk';
import { useEffect, type ComponentType } from 'react';
import { useAddress } from './address';
import { Now } from './Changing';
import { Admins } from './Admins';
import { Maps } from './Maps';
import { Overview } from './Overview';
import { Players } from './Players';
import { Plugins } from './Plugins';
import { Settings } from './Settings';
import { useWords } from './words';

export type Go = (part: string, instead?: boolean) => void;

const parts: Record<string, ComponentType<{ go: Go }>> = { overview: Overview, maps: Maps, players: Players, settings: Settings, plugins: Plugins, admins: Admins };

export default function Page() {
    const { t, silent, dir } = useWords();
    const list = useServerPermission('file.read');
    const content = useServerPermission('file.read-content');
    const reads = list && content;
    const speaks = useServerPermission('control.console');
    const maps = useServerPermission('ext.cs2.maps');
    const players = useServerPermission('ext.cs2.players');
    const settings = useServerPermission('ext.cs2.settings');
    const plugins = useServerPermission('ext.cs2.plugins');
    const admins = useServerPermission('ext.cs2.admins');
    const open = ['overview', maps && 'maps', players && speaks && 'players', reads && settings && 'settings', reads && plugins && 'plugins', reads && admins && 'admins'].filter((one) => typeof one === 'string');
    const [chosen, go] = useAddress();
    const part = open.includes(chosen) ? chosen : 'overview';
    const Part = parts[part]!;
    // On a phone the tabs scroll sideways.
    useEffect(() => {
        document.getElementById(`cstwo-tab-${part}`)?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
    }, [part, silent]);

    // On a slow panel the words take a while. The sign says that something comes.
    if (silent) return <div className='cstwo-waiting'><Spinner /></div>;

    return (
        <ServerContentBlock title={t('title')}>
            <div dir={dir} className='cstwo-page'>
                <PageHeading title={t('title')} description={t('about')} />
                <div role='tablist' data-game-parts aria-label={t('title')} className='cstwo-tabs'>
                    {open.map((one, n) => (
                        <button
                            key={one}
                            type='button'
                            role='tab'
                            id={`cstwo-tab-${one}`}
                            aria-selected={part === one}
                            aria-controls='cstwo-part'
                            tabIndex={part === one ? 0 : -1}
                            className='cstwo-tab'
                            onClick={() => go(one)}
                            onKeyDown={(event) => {
                                const right = getComputedStyle(event.currentTarget).direction === 'rtl' ? -1 : 1;
                                const step = event.key === 'ArrowRight' ? right : event.key === 'ArrowLeft' ? -right : 0;
                                if (!step) return;
                                const next = open[(n + step + open.length) % open.length]!;
                                go(next, true);
                                document.getElementById(`cstwo-tab-${next}`)?.focus();
                            }}
                        >
                            {t(`tabs.${one}`)}
                        </button>
                    ))}
                </div>
                <Now />
                <div role='tabpanel' id='cstwo-part' aria-labelledby={`cstwo-tab-${part}`} key={part} className='cstwo-part'>
                    <Part go={go} />
                </div>
            </div>
        </ServerContentBlock>
    );
}
