import { Alert, Button, Card, Input, Select, toast, useServerPermission } from '@pterodactyl/sdk';
import { useRef, useState } from 'react';
import { upload, useApi, useChange, useRead, type From, type Plugins as Data } from './api';
import { Change } from './Changing';
import { Ask, Line, Name, Pending, Quiet, Row, Small } from './ui';
import { ago, listed, size, useWords } from './words';

type Program = 'metamod' | 'sharp';
type Found = { address: string; repo: string; tag: string; assets: { name: string; size: number; sum: boolean }[] };
type Doing = { do: 'program' | 'remove'; what: Program } | { do: 'asset' } | { do: 'file'; file: string };
const NAMES = { metamod: 'Metamod:Source', sharp: 'CounterStrikeSharp' };

export function Plugins() {
    const { t, locale, dir, problem } = useWords();
    const api = useApi();
    const rights = [useServerPermission('file.create'), useServerPermission('file.update')].every(Boolean);
    const deletes = useServerPermission('file.delete');
    const archives = useServerPermission('file.archive');
    const speaks = useServerPermission('control.console');
    const fetches = rights && deletes && archives;
    const query = useRead<Data>('plugins', 'plugins');
    const [doing, setDoing] = useState<Doing | null>(null);
    const [drop, setDrop] = useState<string | null>(null);
    const [address, setAddress] = useState('');
    const [found, setFound] = useState<Found | null>(null);
    const [asset, setAsset] = useState('');
    const [newest, setNewest] = useState<Record<string, string> | null>(null);
    const [said, setSaid] = useState<string | null>(null);
    const [percent, setPercent] = useState<number | null>(null);
    const [failed, setFailed] = useState<unknown>(null);
    const input = useRef<HTMLInputElement>(null);
    const news = useChange((api) => api.get<{ newest: Record<string, string> }>('plugins/news'), (data) => setNewest(data.newest));
    const ask = useChange((api) => api.send<{ said: string }>('post', 'plugins/ask'), (data) => setSaid(data.said));
    const find = useChange((api, at: string) => api.send<Omit<Found, 'address'>>('post', 'plugins/find', { address: at }), (data, at) => { setFound({ ...data, address: at }); setAsset(data.assets[0]!.name); });
    const turn = useChange((api, one: { name: string; on: boolean }) => api.send('put', 'plugins/turn', one), (_, one) => toast.success(t(one.on ? 'plug.turned_on' : 'plug.turned_off')));
    const away = useChange((api) => api.send('post', 'plugins/delete', { name: drop }), () => { setDrop(null); toast.success(t('plug.deleted')); });
    const forget = useChange((api, file: string) => api.send('post', 'plugins/forget', { file }));
    const data = query.data;
    if (!data) return <Pending error={query.error} again={query.refetch} />;
    const send = async (file: File) => {
        setFailed(null);
        setPercent(0);
        try {
            if (!/\.zip$/i.test(file.name)) throw { response: { data: { stop: 'zip_only' } } };
            await upload(api, file, setPercent);
            await api.renew();
        } catch (error) {
            setFailed(error);
        }
        setPercent(null);
        if (input.current) input.current.value = '';
    };
    const from = (one: From, name: string) => {
        const next = newest?.[name];
        return listed([one?.tag ?? t('plug.version_unknown'), one?.repo ?? '', next ? (next === one?.tag ? t('plug.newest') : t('plug.newer', { tag: next })) : ''].filter(Boolean), locale);
    };
    const program = (what: Program, about: string) => (
        <Row tone={data[what].there ? 'good' : 'off'} title={<bdi>{NAMES[what]}</bdi>} about={data[what].there ? <bdi dir={dir}>{from(data[what].from, what)}</bdi> : about}>
            {fetches && data.online && (what === 'metamod' || data.metamod.there) && <Small onClick={() => setDoing({ do: 'program', what })}>{t(data[what].there ? 'plug.update' : 'plug.install')}</Small>}
            {rights && deletes && data[what].there && <Small onClick={() => setDoing({ do: 'remove', what })}>{t('remove')}</Small>}
        </Row>
    );
    const what = doing && 'what' in doing ? NAMES[doing.what] : doing?.do === 'file' ? doing.file : (found?.repo ?? '');
    const shown = (error: unknown) => !!error && <p role='alert' className='cstwo-wrong'>{problem(error)}</p>;
    return (
        <div className='cstwo-stack'>
            {data.metamod.there && data.line !== 'on' && <Alert type='warning'>{t('checks.line')}</Alert>}
            <Card title={t('plug.programs')}>
                <Quiet>{t('plug.programs_about')}</Quiet>
                <ul className='cstwo-rows'>
                    {program('metamod', t('plug.metamod_about'))}
                    {program('sharp', t(data.metamod.there ? 'plug.sharp_about' : 'stops.metamod_first'))}
                </ul>
                <div className='cstwo-row'>
                    {data.online && (data.metamod.there || data.sharp.there) && <Small disabled={news.isPending} onClick={() => news.mutate()}>{t('plug.look')}</Small>}
                    {data.state === 'running' && speaks && data.metamod.there && <Small disabled={ask.isPending} onClick={() => ask.mutate()}>{t('plug.ask')}</Small>}
                </div>
                {!data.online && <Quiet>{t('stops.online_off')}</Quiet>}
                {shown(news.error ?? ask.error)}
                {said !== null && <pre dir='ltr' className='cstwo-answer'>{said || t('overview.no_answer')}</pre>}
            </Card>

            {data.sharp.there && (
                <Card title={t('plug.list')}>
                    {data.plugins.length === 0 ? <Quiet>{t('plug.none')}</Quiet> : (
                        <ul className='cstwo-rows'>
                            {data.plugins.map((one) => (
                                <Row key={`${one.name}${one.on}`} tone={!one.on ? 'off' : one.whole ? 'good' : 'bad'} title={<Name>{one.name}</Name>} about={listed([t(!one.whole ? 'plug.broken' : one.on ? 'on' : 'off'), one.from || newest?.[one.name] ? from(one.from, one.name) : ''].filter(Boolean), locale)}>
                                    {rights && <Small disabled={turn.isPending} onClick={() => turn.mutate({ name: one.name, on: !one.on })}>{t(one.on ? 'plug.turn_off' : 'plug.turn_on')}</Small>}
                                    {fetches && data.online && one.from?.repo && <Small disabled={find.isPending} onClick={() => { setAddress(`https://github.com/${one.from!.repo}`); find.mutate(`https://github.com/${one.from!.repo}`); }}>{t('plug.update')}</Small>}
                                    {rights && deletes && <Small onClick={() => { away.reset(); setDrop(one.name); }}>{t('delete')}</Small>}
                                </Row>
                            ))}
                        </ul>
                    )}
                    <Quiet>{t('plug.next_start')}</Quiet>
                    {shown(turn.error)}
                </Card>
            )}

            {data.sharp.there && fetches && (
                <Card title={t('plug.add')}>
                    <Quiet>{t('plug.add_about')}</Quiet>
                    {data.online && (
                        <form className='cstwo-bar' onSubmit={(event) => { event.preventDefault(); setFound(null); find.mutate(address.trim()); }}>
                            <Input dir='ltr' aria-label={t('plug.address')} placeholder='https://github.com/owner/plugin' maxLength={300} value={address} onChange={(event) => setAddress(event.target.value)} />
                            <Small type='submit' disabled={!address.trim() || find.isPending}>{t('plug.find')}</Small>
                        </form>
                    )}
                    {shown(find.error)}
                    {found && (
                        <div className='cstwo-ask'>
                            <Line id='cstwo-asset' label={t('plug.asset', { tag: found.tag })} help={t(found.assets.find((one) => one.name === asset)?.sum ? 'plug.sum' : 'plug.no_sum')}>
                                <Select id='cstwo-asset' value={asset} onChange={(one) => setAsset(String(one))} options={found.assets.map((one) => ({ value: one.name, label: `${one.name} (${size(one.size, locale)})` }))} />
                            </Line>
                            <Button onClick={() => setDoing({ do: 'asset' })}>{t('plug.install')}</Button>
                        </div>
                    )}
                    {data.arrivals.length > 0 && (
                        <ul className='cstwo-rows'>
                            {data.arrivals.map((one) => (
                                <Row key={one.name} title={<Name>{one.name}</Name>} about={listed([size(one.size, locale), ago(one.changed, locale)], locale)}>
                                    <Small onClick={() => setDoing({ do: 'file', file: one.name })}>{t('plug.install')}</Small>
                                    <Small disabled={forget.isPending} onClick={() => forget.mutate(one.name)}>{t('delete')}</Small>
                                </Row>
                            ))}
                        </ul>
                    )}
                    <input ref={input} type='file' hidden accept='.zip' onChange={(event) => event.target.files?.[0] && void send(event.target.files[0])} />
                    {percent === null ? <Button isSecondary color='grey' className='cstwo-text' onClick={() => input.current?.click()}>{t('plug.upload')}</Button> : <div className='cstwo-moving'><Quiet>{t('plug.sending', { percent })}</Quiet><progress max={100} value={percent} aria-label={t('plug.upload')} /></div>}
                    {shown(failed ?? forget.error)}
                </Card>
            )}

            <Change
                open={doing !== null}
                title={t(doing?.do === 'remove' ? 'plug.remove_ask' : 'plug.install_ask', { name: what })}
                go={t(doing?.do === 'remove' ? 'remove' : 'plug.install')}
                danger={doing?.do === 'remove'}
                state={data.state}
                must={doing !== null && 'what' in doing}
                run={(api, restart) => (doing?.do === 'program' ? api.send('post', 'plugins/program', { what: doing.what, restart }) : doing?.do === 'remove' ? api.send('post', 'plugins/program/remove', { what: doing.what, restart }) : doing?.do === 'file' ? api.send('post', 'plugins/install', { file: doing.file, restart }) : api.send('post', 'plugins/install', { address: found!.address, asset, restart }))}
                onClose={() => { setDoing(null); setFound(null); }}
            >
                <p>{t(doing?.do === 'remove' ? (doing.what === 'sharp' ? 'plug.remove_sharp' : 'plug.remove_metamod') : doing && 'what' in doing ? 'plug.install_program' : 'plug.install_about')}</p>
            </Change>
            <Ask open={drop !== null} title={t('plug.delete_ask', { name: drop ?? '' })} go={t('delete')} danger pending={away.isPending} error={away.error} onClose={() => setDrop(null)} onGo={() => away.mutate()}>
                <p>{t('plug.delete_about')}</p>
            </Ask>
        </div>
    );
}
