import { Button, Card, Input, Select, Switch, toast, useNavigationBlocker, useServerPermission } from '@pterodactyl/sdk';
import { useState } from 'react';
import { sure } from './address';
import { useChange, useRead, type Favourite, type Kind, type Maps as Data } from './api';
import { Ask, Line, Name, Pending, Picks, Quiet, Row, Small } from './ui';
import { listed, useWords } from './words';

export function Maps() {
    const { t, locale, problem } = useWords();
    const speaks = useServerPermission('control.console');
    const creates = useServerPermission('file.create');
    const updates = useServerPermission('file.update');
    const query = useRead<Data>('maps', 'maps');
    const [kind, setKind] = useState<Kind>('map');
    const [map, setMap] = useState('');
    const [typed, setTyped] = useState('');
    const [mode, setMode] = useState('');
    const [atStart, setAtStart] = useState(false);
    const [name, setName] = useState('');
    const [ask, setAsk] = useState<Favourite | null>(null);
    const [cycle, setCycle] = useState<{ maps: string[]; mode: string } | null>(null);
    const [next, setNext] = useState('');
    const change = useChange((api) => api.send<{ now: string | null; kept: boolean | null }>('post', 'maps', { ...ask, start: atStart && ask?.kind === 'map' }), (data) => {
        setAsk(null);
        toast.success(data.now ? t('maps.now', { name: data.now }) : t('maps.sent'));
        if (data.kept === false) toast.error(t('maps.not_kept'));
    });
    const favour = useChange((api, one: Favourite & { do: 'add' | 'remove' }) => api.send('put', 'maps/favourites', one), () => { setName(''); toast.success(t('saved')); });
    const save = useChange((api, now: boolean) => api.send<{ told: boolean }>('put', 'maps/cycle', { ...cycle, sum: query.data!.sum, now }), ({ told }, now) => { setCycle(null); toast.success(t(now && !told ? 'saved_untold' : 'saved')); });
    useNavigationBlocker(() => cycle !== null, { confirm: sure(t('leave_page')) });
    const data = query.data;
    if (!data) return <Pending error={query.error} again={query.refetch} />;
    const running = data.state === 'running';
    const value = kind === 'map' ? map || data.now || data.maps[0]?.name || '' : typed.trim();
    const fits = data.maps.find((one) => one.name === value)?.modes;
    const modes = [{ value: '', label: t('maps.same_mode') }, ...data.modes.map((one) => ({ value: one, label: t(`mode.${one}`) }))];
    const chosen: Favourite = { kind, value, mode: mode || null, name: name.trim() };
    const title = (one: Favourite) => one.name || one.value;
    const now = cycle ?? { maps: data.cycle?.maps ?? [], mode: data.cycle?.mode ?? 'casual' };
    const move = (at: number, by: number) => {
        const maps = [...now.maps];
        const [one] = maps.splice(at, 1);
        maps.splice(at + by, 0, one!);
        setCycle({ ...now, maps });
    };
    const options = data.maps.map((one) => ({ value: one.name, label: one.name }));
    return (
        <div className='cstwo-stack'>
            <Card title={t('maps.change')}>
                <Picks label={t('maps.from')} value={kind} onChange={setKind} options={(['map', 'workshop', 'collection'] as const).map((one) => ({ value: one, label: t(`maps.kind_${one}`) }))} />
                <div className='cstwo-line'>
                    {kind === 'map' ? (
                        <Line id='cstwo-map' label={t('overview.map')}><Select id='cstwo-map' value={value} onChange={(one) => setMap(String(one))} options={options} /></Line>
                    ) : (
                        <Line id='cstwo-typed' label={t('maps.address')} help={t('maps.address_about')}><Input id='cstwo-typed' dir='ltr' maxLength={300} value={typed} onChange={(event) => setTyped(event.target.value)} /></Line>
                    )}
                    <Line id='cstwo-mode' label={t('maps.mode')} help={fits && mode && !fits.includes(mode) ? t('maps.unfit') : fits ? t('maps.fits', { modes: listed(fits.map((one) => t(`mode.${one}`)), locale) }) : undefined}><Select id='cstwo-mode' value={mode} onChange={(one) => setMode(String(one))} options={modes} /></Line>
                </div>
                <div className='cstwo-row'>
                    {speaks && <Button disabled={!running || !value} onClick={() => { change.reset(); setAsk(chosen); }}>{t('maps.go')}</Button>}
                    {!running && <Quiet>{t('overview.off')}</Quiet>}
                </div>
                <form className='cstwo-bar' onSubmit={(event) => { event.preventDefault(); if (value) favour.mutate({ ...chosen, do: 'add' }); }}>
                    <Input aria-label={t('maps.name')} placeholder={t('maps.name')} maxLength={60} value={name} onChange={(event) => setName(event.target.value)} />
                    <Small type='submit' disabled={!value || favour.isPending}>{t('maps.keep')}</Small>
                </form>
                {!!favour.error && <p role='alert' className='cstwo-wrong'>{problem(favour.error)}</p>}
            </Card>

            <Card title={t('maps.favourites')}>
                {data.favourites.length === 0 ? <Quiet>{t('maps.no_favourites')}</Quiet> : (
                    <ul className='cstwo-rows'>
                        {data.favourites.map((one, at) => (
                            <Row key={`${at}${one.value}`} title={<Name>{title(one)}</Name>} about={listed([t(`maps.kind_${one.kind}`), one.name ? one.value : '', one.mode ? t(`mode.${one.mode}`) : ''].filter(Boolean), locale)}>
                                {speaks && running && <Small onClick={() => { change.reset(); setAsk(one); }}>{t('maps.go')}</Small>}
                                <Small disabled={favour.isPending} onClick={() => favour.mutate({ ...one, do: 'remove' })}>{t('remove')}</Small>
                            </Row>
                        ))}
                    </ul>
                )}
            </Card>

            {data.reads && (
                <Card title={t('cycle.title')}>
                    <Quiet>{t('cycle.about')}</Quiet>
                    {data.cycle === null ? <p role='alert' className='cstwo-wrong'>{t('stops.cycle_unreadable')}</p> : (
                        <>
                            {now.maps.length === 0 ? <Quiet>{t('cycle.none')}</Quiet> : (
                                <ol className='cstwo-rows'>
                                    {now.maps.map((one, at) => (
                                        <Row key={one} title={<><span className='cstwo-number'>{at + 1}</span> <Name>{one}</Name></>}>
                                            {creates && updates && (
                                                <>
                                                    <Small disabled={at === 0} aria-label={t('cycle.up_one', { name: one })} onClick={() => move(at, -1)}>{t('cycle.up')}</Small>
                                                    <Small disabled={at === now.maps.length - 1} aria-label={t('cycle.down_one', { name: one })} onClick={() => move(at, 1)}>{t('cycle.down')}</Small>
                                                    <Small aria-label={t('cycle.out_one', { name: one })} onClick={() => setCycle({ ...now, maps: now.maps.filter((each) => each !== one) })}>{t('remove')}</Small>
                                                </>
                                            )}
                                        </Row>
                                    ))}
                                </ol>
                            )}
                            {creates && updates && (
                                <>
                                    <div className='cstwo-bar'>
                                        <Select aria-label={t('cycle.add')} value={next} onChange={(one) => setNext(String(one))} options={[{ value: '', label: t('cycle.choose') }, ...options.filter((one) => !now.maps.includes(one.value))]} />
                                        <Small disabled={!next} onClick={() => { setCycle({ ...now, maps: [...now.maps, next] }); setNext(''); }}>{t('cycle.add')}</Small>
                                    </div>
                                    <Line id='cstwo-cycle-mode' label={t('cycle.mode')}><Select id='cstwo-cycle-mode' value={now.mode} onChange={(one) => setCycle({ ...now, mode: String(one) })} options={modes.slice(1)} /></Line>
                                </>
                            )}
                            <Quiet>{data.start.group === data.group ? t('cycle.at_start') : t('cycle.not_at_start', { group: data.group })}</Quiet>
                            {cycle && (
                                <div className='cstwo-save'>
                                    <span>{t('settings.unsaved')}</span>
                                    <Small onClick={() => { save.reset(); setCycle(null); }}>{t('discard')}</Small>
                                    <Small disabled={save.isPending} onClick={() => save.mutate(false)}>{t('save')}</Small>
                                    {running && speaks && cycle.maps.length > 0 && <Button isLoading={save.isPending} onClick={() => save.mutate(true)}>{t('cycle.now')}</Button>}
                                    {!!save.error && <p role='alert' className='cstwo-wrong'>{problem(save.error)}</p>}
                                </div>
                            )}
                        </>
                    )}
                </Card>
            )}

            <Ask open={ask !== null} title={ask ? t('maps.ask', { name: title(ask) }) : ''} go={t('maps.go')} pending={change.isPending} error={change.error} onClose={() => setAsk(null)} onGo={() => change.mutate()}>
                <Quiet>{t(ask?.kind === 'map' ? 'maps.ask_about' : 'maps.ask_workshop')}</Quiet>
                {ask?.kind === 'map' && data.start.open && <Switch checked={atStart} onChange={setAtStart} label={t('maps.at_start')} />}
            </Ask>
        </div>
    );
}
