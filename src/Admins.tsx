import { Alert, Button, Card, Input, toast, useNavigationBlocker, useServerPermission } from '@pterodactyl/sdk';
import { useState } from 'react';
import { sure } from './address';
import { useApi, useChange, useRead, type Admins as Data, type Person } from './api';
import type { Go } from './Page';
import { Ask, Line, Name, Pending, Quiet, Row, Small } from './ui';
import { listed, useWords } from './words';

/** The rights CounterStrikeSharp knows by itself; plugins bring more. */
const FLAGS = ['reservation', 'generic', 'kick', 'ban', 'unban', 'vip', 'slay', 'changemap', 'cvar', 'config', 'chat', 'vote', 'password', 'rcon', 'cheats', 'root'];
const known = (flag: string) => (flag.startsWith('@css/') && FLAGS.includes(flag.slice(5)) ? flag.slice(5) : '');
const words = (text: string) => text.split(/[\s,]+/).filter(Boolean);
const empty: Person = { was: '', name: '', identity: '', steam: null, flags: [], groups: [], immunity: null, more: false };

export function Admins({ go }: { go: Go }) {
    const { t } = useWords();
    const query = useRead<Data>('admins', 'admins');
    const data = query.data;
    if (!data) return <Pending error={query.error} again={query.refetch} />;
    if (!data.sharp) return <Card title={t('tabs.admins')}><Quiet>{t('admins.needs')}</Quiet><Button isSecondary color='grey' className='cstwo-text' onClick={() => go('plugins')}>{t('tabs.plugins')}</Button></Card>;
    if (!data.people || !data.groups) return <p role='alert' className='cstwo-wrong'>{t('stops.admins_unreadable')}</p>;
    return <Lists key={data.sum} data={{ ...data, people: data.people, groups: data.groups }} />;
}

function Lists({ data }: { data: Data & { people: Person[]; groups: Person[] } }) {
    const { t, locale, problem } = useWords();
    const writes = [useServerPermission('file.create'), useServerPermission('file.update')].every(Boolean);
    const [lists, setLists] = useState({ people: data.people, groups: data.groups });
    const [open, setOpen] = useState<{ list: 'people' | 'groups'; at: number } | null>(null);
    const changed = JSON.stringify(lists) !== JSON.stringify({ people: data.people, groups: data.groups });
    const save = useChange((api) => api.send<{ told: boolean }>('put', 'admins', { ...lists, sum: data.sum }), ({ told }) => toast.success(t(told ? 'admins.told' : 'admins.saved')));
    useNavigationBlocker(() => changed && !save.isSuccess, { confirm: sure(t('leave_page')) });
    const flag = (one: string) => (known(one) ? t(`flag.${known(one)}`) : one);
    const list = (which: 'people' | 'groups') => (
        <Card title={t(`admins.${which}`)}>
            <Quiet>{t(`admins.${which}_about`)}</Quiet>
            {lists[which].length > 0 && (
                <ul className='cstwo-rows'>
                    {lists[which].map((one, at) => (
                        <Row key={at} title={<Name>{one.name}</Name>} about={listed([one.steam ?? one.identity, ...one.groups, ...one.flags.map(flag), one.immunity !== null ? t('admins.immune', { count: one.immunity }) : ''].filter(Boolean), locale)}>
                            {writes && <Small onClick={() => setOpen({ list: which, at })}>{t('admins.edit')}</Small>}
                            {writes && <Small onClick={() => setLists((old) => ({ ...old, [which]: old[which].filter((_, n) => n !== at) }))}>{t('remove')}</Small>}
                        </Row>
                    ))}
                </ul>
            )}
            {writes && <Small onClick={() => setOpen({ list: which, at: -1 })}>{t(`admins.add_${which}`)}</Small>}
        </Card>
    );
    return (
        <div className='cstwo-stack'>
            {data.remarks && <Alert type='warning'>{t('admins.remarks')}</Alert>}
            {list('people')}
            {list('groups')}
            {changed && !save.isSuccess && (
                <div className='cstwo-save'>
                    <span>{t('settings.unsaved')}</span>
                    <Button isSecondary color='grey' className='cstwo-text' onClick={() => { save.reset(); setLists({ people: data.people, groups: data.groups }); }}>{t('discard')}</Button>
                    <Button isLoading={save.isPending} onClick={() => save.mutate()}>{t('save')}</Button>
                    {!!save.error && <p role='alert' className='cstwo-wrong'>{problem(save.error)}</p>}
                </div>
            )}
            {open && (
                <Edit
                    key={`${open.list}${open.at}`}
                    group={open.list === 'groups'}
                    groups={lists.groups.map((one) => one.name)}
                    start={lists[open.list][open.at] ?? empty}
                    onClose={() => setOpen(null)}
                    onDone={(one) => {
                        setLists((old) => ({ ...old, [open.list]: open.at < 0 ? [...old[open.list], one] : old[open.list].map((each, n) => (n === open.at ? one : each)) }));
                        setOpen(null);
                    }}
                />
            )}
        </div>
    );
}

function Edit({ group, groups, start, onClose, onDone }: { group: boolean; groups: string[]; start: Person; onClose: () => void; onDone: (one: Person) => void }) {
    const { t } = useWords();
    const api = useApi();
    const [one, setOne] = useState(start);
    const [other, setOther] = useState(start.flags.filter((each) => !known(each)).join(' '));
    const [immunity, setImmunity] = useState(start.immunity === null ? '' : String(start.immunity));
    const [error, setError] = useState<unknown>(null);
    const [busy, setBusy] = useState(false);
    const turn = (list: 'flags' | 'groups', value: string) => setOne((old) => ({ ...old, [list]: old[list].includes(value) ? old[list].filter((each) => each !== value) : [...old[list], value] }));
    const done = async () => {
        setError(null);
        setBusy(true);
        try {
            const next = { ...one, name: one.name.trim(), flags: [...one.flags.filter(known), ...words(other)], immunity: immunity.trim() === '' ? null : Number(immunity) };
            // What stands in the file already is not asked about again.
            if (!group && one.identity !== start.identity) {
                next.steam = (await api.send<{ steam: string }>('post', 'admins/account', { typed: one.identity })).steam;
                next.identity = next.steam;
            }
            onDone(next);
        } catch (problem) {
            setError(problem);
            setBusy(false);
        }
    };
    const good = (group ? /^#[\w.-]+\/[\w.-]+$/.test(one.name.trim()) : one.name.trim() !== '' && one.identity.trim() !== '') && /^\d{0,7}$/.test(immunity.trim());
    const all = [...new Set([...groups, ...one.groups])];
    return (
        <Ask open title={t(start.name ? 'admins.edit' : group ? 'admins.add_groups' : 'admins.add_people')} go={t('admins.done')} pending={busy} error={error} disabled={!good} onClose={onClose} onGo={() => void done()}>
            <Line id='cstwo-name' label={t('admins.name')} help={group ? t('admins.group_name') : undefined}><Input id='cstwo-name' dir={group ? 'ltr' : undefined} maxLength={64} placeholder={group ? '#css/helper' : ''} value={one.name} onChange={(event) => setOne({ ...one, name: event.target.value })} /></Line>
            {!group && <Line id='cstwo-account' label={t('admins.account')} help={t('admins.account_about')}><Input id='cstwo-account' dir='ltr' maxLength={200} value={one.identity} onChange={(event) => setOne({ ...one, identity: event.target.value })} /></Line>}
            {!group && all.length > 0 && (
                <div className='cstwo-line'>
                    <strong>{t('admins.in_groups')}</strong>
                    <div className='cstwo-picks' role='group' aria-label={t('admins.in_groups')}>{all.map((each) => <button key={each} type='button' aria-pressed={one.groups.includes(each)} onClick={() => turn('groups', each)}><bdi dir='ltr'>{each}</bdi></button>)}</div>
                </div>
            )}
            <div className='cstwo-line'>
                <strong>{t('admins.may')}</strong>
                <div className='cstwo-picks' role='group' aria-label={t('admins.may')}>{FLAGS.map((each) => <button key={each} type='button' aria-pressed={one.flags.includes(`@css/${each}`)} onClick={() => turn('flags', `@css/${each}`)}>{t(`flag.${each}`)}</button>)}</div>
            </div>
            <Line id='cstwo-other' label={t('admins.other')} help={t('admins.other_about')}><Input id='cstwo-other' dir='ltr' maxLength={1000} placeholder='@plugin/right' value={other} onChange={(event) => setOther(event.target.value)} /></Line>
            <Line id='cstwo-immunity' label={t('admins.immunity')} help={t('admins.immunity_about')}><Input id='cstwo-immunity' dir='ltr' inputMode='numeric' maxLength={7} value={immunity} onChange={(event) => setImmunity(event.target.value)} /></Line>
        </Ask>
    );
}
