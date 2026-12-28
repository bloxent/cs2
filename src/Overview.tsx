import { Button, Card, Switch, toast, useServerPermission } from '@pterodactyl/sdk';
import { useState } from 'react';
import { useChange, useRead, type Change as Made, type Overview as Data } from './api';
import type { Go } from './Page';
import { Ask, Dot, Name, Pending, Quiet, Row, Small } from './ui';
import { exactly, gigabytes, listed, span, useWords } from './words';

export function Overview({ go }: { go: Go }) {
    const { t, locale, problem } = useWords();
    const start = useServerPermission('control.start');
    const stop = useServerPermission('control.stop');
    const restarts = useServerPermission('control.restart');
    const creates = useServerPermission('file.create');
    const updates = useServerPermission('file.update');
    const deletes = useServerPermission('file.delete');
    const speaks = useServerPermission('control.console');
    const writes = creates && updates;
    const areas: Record<string, boolean> = { maps: useServerPermission('ext.cs2.maps'), settings: useServerPermission('ext.cs2.settings'), plugins: useServerPermission('ext.cs2.plugins'), admins: useServerPermission('ext.cs2.admins') };
    const query = useRead<Data>('overview', 'overview', { every: 15_000 });
    const [undo, setUndo] = useState<Made | null>(null);
    const [again, setAgain] = useState(false);
    const [out, setOut] = useState(false);
    const power = useChange((api) => api.power('start'));
    const line = useChange((api, on: boolean) => api.send<{ state: string }>('put', 'line', { on }), (data, on) => {
        setOut(false);
        toast.success(t(on ? (data.state === 'offline' ? 'plug.repaired' : 'plug.repaired_next') : 'plug.taken_out'));
    });
    const keep = useChange((api, value: { repair: boolean; restart: boolean }) => api.send('put', 'keep', value), () => toast.success(t('saved')));
    const back = useChange((api) => api.send('post', `undo/${undo!.id}`), () => {
        setUndo(null);
        toast.success(t('changes.back_done'));
    });
    const restart = useChange((api) => api.send('post', 'restart'), () => setAgain(false));
    const look = useChange(async (api) => api.client.setQueryData(api.key('overview'), await api.get<Data>('overview', { new: 1 })));
    const data = query.data;
    if (!data) return <Pending error={query.error} again={query.refetch} />;
    const running = data.state === 'running';
    const { look: seen, memory, parts } = data;
    const quiet = t(running ? 'overview.no_answer' : 'overview.off');
    const bots = seen?.bots ? t('overview.bots', { count: seen.bots }) : '';
    return (
        <div className='cstwo-stack'>
            <dl className='cstwo-facts'>
                <div>
                    <dt>{t('overview.server')}</dt>
                    <dd><Dot tone={running ? 'good' : data.state === 'offline' ? 'off' : 'warn'} />{t(`state.${data.state}`)}</dd>
                    <Quiet>{seen?.name ? <Name>{seen.name}</Name> : running ? t('overview.up', { time: span(data.up / 60, locale) }) : ''}</Quiet>
                </div>
                <div>
                    <dt>{t('overview.map')}</dt>
                    <dd>{seen?.map ? <Name>{seen.map}</Name> : t('overview.unknown')}</dd>
                    <Quiet>{seen ? (data.mode ? t('overview.starts_as', { mode: t(`mode.${data.mode}`) }) : '') : quiet}</Quiet>
                </div>
                <div>
                    <dt>{t('overview.players')}</dt>
                    <dd>{!running ? '0' : seen?.humans === null || !seen ? t('overview.unknown') : (seen.most ?? data.most) ? t('overview.of', { count: seen.humans, most: (seen.most ?? data.most)! }) : String(seen.humans)}</dd>
                    <Quiet>{seen ? bots : quiet}</Quiet>
                </div>
                <div>
                    <dt>{t('overview.memory')}</dt>
                    <dd><bdi>{gigabytes(running ? memory.now : 0, locale)}</bdi></dd>
                    <Quiet>{memory.limit ? t('overview.limit', { most: gigabytes(memory.limit, locale) }) : t('overview.no_limit')}</Quiet>
                </div>
            </dl>

            <Card title={t('overview.now')}>
                {!data.reads ? <Quiet>{t('overview.no_files')}</Quiet> : (
                    <ul className='cstwo-rows'>
                        {!data.problems.some((one) => one.level === 'bad') && <li className='cstwo-row'><Dot tone='good' /><div className='cstwo-grow'>{t('overview.fine')}</div></li>}
                        {data.problems.map((one) => (
                            <li key={one.word} className='cstwo-row'>
                                <Dot tone={one.level === 'bad' ? 'bad' : 'off'} />
                                <div className='cstwo-grow'>{t(`checks.${one.word}`)}</div>
                                {one.to === 'repair' && areas.plugins && writes && <Button isLoading={line.isPending} onClick={() => line.mutate(true)}>{t('plug.repair')}</Button>}
                                {one.to === 'plugins' && areas.plugins && <Button isSecondary color='grey' className='cstwo-text' onClick={() => go('plugins')}>{t('overview.look')}</Button>}
                            </li>
                        ))}
                    </ul>
                )}
                <div className='cstwo-row'>
                    {data.state === 'offline' && start && <Button isLoading={power.isPending} onClick={() => power.mutate()}>{t('overview.start')}</Button>}
                    {running && start && stop && restarts && <Small onClick={() => setAgain(true)}>{t('restart.title')}</Small>}
                    {running && speaks && <Small disabled={look.isPending} onClick={() => look.mutate()}>{t('overview.ask')}</Small>}
                </div>
                {!!(power.error ?? line.error ?? look.error) && <p role='alert' className='cstwo-wrong'>{problem(power.error ?? line.error ?? look.error)}</p>}
            </Card>

            {parts && (
                <Card title={t('plug.programs')}>
                    <ul className='cstwo-rows'>
                        <Row tone={parts.metamod ? (parts.line === 'on' ? 'good' : 'bad') : 'off'} title={<bdi>Metamod:Source</bdi>} about={t(!parts.metamod ? 'plug.not_there' : parts.line === 'on' ? 'plug.loads' : 'plug.not_loaded')}>
                            {parts.metamod && parts.line === 'on' && areas.plugins && writes && <Small onClick={() => setOut(true)}>{t('plug.without')}</Small>}
                        </Row>
                        <Row tone={parts.sharp ? (parts.metamod && parts.line === 'on' ? 'good' : 'bad') : 'off'} title={<bdi>CounterStrikeSharp</bdi>} about={t(!parts.sharp ? 'plug.not_there' : parts.metamod && parts.line === 'on' ? 'plug.loads' : 'plug.not_loaded')} />
                    </ul>
                    {parts.metamod && areas.plugins && writes && (
                        <div className='cstwo-ask'>
                            <Switch checked={data.keep.repair} disabled={keep.isPending} onChange={(repair) => keep.mutate({ repair, restart: data.keep.restart })} label={t('keep.repair')} />
                            {data.keep.repair && start && stop && speaks && <Switch checked={data.keep.restart} disabled={keep.isPending} onChange={(again) => keep.mutate({ repair: true, restart: again })} label={t('keep.restart')} />}
                            <Quiet>{t(data.keep.note ? `stops.${data.keep.note}` : 'keep.about')}</Quiet>
                            {!!keep.error && <p role='alert' className='cstwo-wrong'>{problem(keep.error)}</p>}
                        </div>
                    )}
                </Card>
            )}

            <Card title={t('overview.about')}>
                <dl className='cstwo-pairs'>
                    {data.address && <div><dt>{t('overview.address')}</dt><dd><bdi dir='ltr'>{data.address}</bdi></dd></div>}
                    <div><dt>{t('overview.version')}</dt><dd>{data.version ? <bdi dir='ltr'>{data.version}</bdi> : t('overview.unknown')}</dd></div>
                </dl>
            </Card>

            <Card title={t('changes.title')}>
                {data.changes.length === 0 ? <Quiet>{t('changes.none')}</Quiet> : (
                    <ul className='cstwo-rows'>
                        {data.changes.map((one) => (
                            <Row key={one.id} title={<>{t(`change.${one.kind}`, { name: one.about.name ?? '' })}{one.undone && <span className='cstwo-tag'>{t('changes.undone')}</span>}</>} about={listed([exactly(one.at, locale), one.about.self ? t('changes.self') : (one.by ?? ''), one.about.tag ?? ''].filter(Boolean), locale)}>
                                {!one.undone && areas[one.area] && writes && deletes && <Small onClick={() => { back.reset(); setUndo(one); }}>{t('changes.back')}</Small>}
                            </Row>
                        ))}
                    </ul>
                )}
            </Card>

            <Ask open={undo !== null} title={undo ? t('changes.ask') : ''} go={t('changes.back')} pending={back.isPending} error={back.error} onClose={() => setUndo(null)} onGo={() => back.mutate()}>
                {undo && <p>{t(`change.${undo.kind}`, { name: undo.about.name ?? '' })}</p>}
                <Quiet>{t('changes.ask_about')}</Quiet>
            </Ask>
            <Ask open={again} title={t('restart.title')} go={t('restart.title')} pending={restart.isPending} error={restart.error} onClose={() => { restart.reset(); setAgain(false); }} onGo={() => restart.mutate()}>
                <p>{t('restart.about')}</p>
            </Ask>
            <Ask open={out} title={t('plug.without')} go={t('plug.take_out')} pending={line.isPending} error={line.error} onClose={() => setOut(false)} onGo={() => line.mutate(false)}>
                <p>{t('plug.without_about')}</p>
            </Ask>
        </div>
    );
}
