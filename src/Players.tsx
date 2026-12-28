import { Button, Card, Input, toast, useServerPermission } from '@pterodactyl/sdk';
import { useState } from 'react';
import { useChange, useRead, type People, type Player } from './api';
import type { Go } from './Page';
import { Ask, Line, Name, Pending, Quiet, Row, Small } from './ui';
import { listed, useWords } from './words';

function Say() {
    const { t, problem } = useWords();
    const [text, setText] = useState('');
    const say = useChange((api) => api.send('post', 'players/say', { text }), () => {
        setText('');
        toast.success(t('players.said'));
    });
    return (
        <form className='cstwo-bar' onSubmit={(event) => { event.preventDefault(); if (text.trim()) say.mutate(); }}>
            <Input aria-label={t('players.say')} placeholder={t('players.say')} maxLength={200} value={text} onChange={(event) => setText(event.target.value)} />
            <Button type='submit' isSecondary color='grey' className='cstwo-text' disabled={!text.trim()} isLoading={say.isPending}>{t('players.send')}</Button>
            {!!say.error && <p role='alert' className='cstwo-wrong'>{problem(say.error)}</p>}
        </form>
    );
}

export function Players({ go }: { go: Go }) {
    const { t, locale, problem } = useWords();
    const plugins = useServerPermission('ext.cs2.plugins');
    const query = useRead<People>('players', 'players', { every: 60_000 });
    const [doing, setDoing] = useState<Player | null>(null);
    const [reason, setReason] = useState('');
    const kick = useChange((api) => api.send<{ gone: boolean | null }>('post', 'players/kick', { id: doing!.id, name: doing!.name, reason }), ({ gone }) => {
        toast[gone === false ? 'error' : 'success'](t(gone === null ? 'players.kick_sent' : gone ? 'players.kicked' : 'players.still'));
        setDoing(null);
    });
    const look = useChange(async (api) => api.client.setQueryData(api.key('players'), await api.get<People>('players', { new: 1 })));
    const data = query.data;
    if (!data) return <Pending error={query.error} again={query.refetch} />;
    const running = data.state === 'running';
    const people = data.status?.players ?? [];
    return (
        <div className='cstwo-stack'>
            <Card title={t('players.here')}>
                {!running ? <Quiet>{t('overview.off')}</Quiet> : data.raw !== null ? (
                    <>
                        <Quiet>{t('players.raw')}</Quiet>
                        <pre dir='ltr' className='cstwo-answer'>{data.raw}</pre>
                    </>
                ) : data.status === null ? <Quiet>{t('overview.no_answer')}</Quiet> : people.length === 0 ? <Quiet>{t((data.status.humans ?? 0) + (data.status.bots ?? 0) > 0 ? 'players.unnamed' : 'players.nobody')}</Quiet> : (
                    <ul className='cstwo-rows'>
                        {people.map((one) => (
                            <Row key={one.id} title={<Name>{one.name || String(one.id)}</Name>} about={one.bot ? t('players.bot') : listed([one.time !== null ? t('players.time', { time: one.time }) : '', one.ping !== null ? t('players.ping', { count: one.ping }) : '', one.steam ?? ''].filter(Boolean), locale)}>
                                <Small onClick={() => { kick.reset(); setReason(''); setDoing(one); }}>{t('players.kick')}</Small>
                            </Row>
                        ))}
                    </ul>
                )}
                {running && <div className='cstwo-row'><Small disabled={look.isPending} onClick={() => look.mutate()}>{t('overview.ask')}</Small></div>}
                {running && <Say />}
                {!!look.error && <p role='alert' className='cstwo-wrong'>{problem(look.error)}</p>}
            </Card>
            <Card title={t('players.bans')}>
                <Quiet>{t('players.bans_about')}</Quiet>
                {plugins && <Button isSecondary color='grey' className='cstwo-text' onClick={() => go('plugins')}>{t('tabs.plugins')}</Button>}
            </Card>
            <Ask open={doing !== null} title={doing ? t('players.kick_ask', { name: doing.name }) : ''} go={t('players.kick')} danger pending={kick.isPending} error={kick.error} onClose={() => setDoing(null)} onGo={() => kick.mutate()}>
                <Quiet>{t('players.kick_about')}</Quiet>
                <Line id='cstwo-reason' label={t('players.reason')}>
                    <Input id='cstwo-reason' maxLength={120} value={reason} onChange={(event) => setReason(event.target.value)} />
                </Line>
            </Ask>
        </div>
    );
}
