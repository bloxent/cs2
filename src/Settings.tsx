import { Alert, Button, Card, Input, Select, Switch, toast, useNavigationBlocker, useServerPermission } from '@pterodactyl/sdk';
import { useState } from 'react';
import { sure } from './address';
import { useChange, useRead, type Row, type Sheet } from './api';
import { Line, Pending, Quiet, Small } from './ui';
import { useWords } from './words';

const GROUPS = ['server', 'match', 'money', 'teams', 'bots', 'voice', 'tv'];
const wrong = (row: Row, value: string | null) =>
    value !== null && (row.kind === 'number' || row.kind === 'decimal') && (!(row.kind === 'number' ? /^\d{1,9}$/ : /^\d{1,9}(\.\d{1,4})?$/).test(value) || Number(value) < (row.min ?? 0) || Number(value) > (row.max ?? Infinity));

function Field({ row, value, disabled, onChange }: { row: Row; value: string | null; disabled: boolean; onChange: (value: string | null) => void }) {
    const { t } = useWords();
    const id = `cstwo-${row.id}`;
    const usual = { value: '', label: t('settings.game') };
    if (row.kind === 'switch') return <Select id={id} disabled={disabled} value={value ?? ''} onChange={(one) => onChange(String(one) || null)} options={[usual, { value: '1', label: t('on') }, { value: '0', label: t('off') }]} />;
    if (row.kind === 'choice') return <Select id={id} disabled={disabled} value={value ?? ''} onChange={(one) => onChange(String(one) || null)} options={[usual, ...row.choices.map((one) => ({ value: one, label: t(`choice.${row.id}_${one}`) }))]} />;
    if (row.kind === 'secret')
        return (
            <div className='cstwo-bar'>
                <Input id={id} type='password' autoComplete='new-password' maxLength={64} disabled={disabled} placeholder={t(row.set && value === null ? 'settings.is_set' : 'settings.not_set')} value={value ?? ''} onChange={(event) => onChange(event.target.value)} />
                {row.set && value === null && !disabled && <Small onClick={() => onChange('')}>{t('remove')}</Small>}
            </div>
        );
    if (row.kind === 'text') return <Input id={id} maxLength={row.max ?? 200} disabled={disabled} placeholder={t('settings.game')} value={value ?? ''} onChange={(event) => onChange(event.target.value || null)} />;
    return <Input id={id} dir='ltr' inputMode='decimal' disabled={disabled} aria-invalid={wrong(row, value)} placeholder={t('settings.game')} value={value ?? ''} onChange={(event) => onChange(event.target.value.trim() || null)} />;
}

export function Settings() {
    const { t } = useWords();
    const [file, setFile] = useState('server');
    const query = useRead<Sheet>(`settings-${file}`, `settings?file=${file}`);
    const files = query.data?.files ?? [file];
    return (
        <div className='cstwo-stack'>
            <Card title={t('settings.where')}>
                <Line id='cstwo-file' label={t('settings.for')} help={t('settings.where_about')}>
                    <Select id='cstwo-file' value={file} onChange={(one) => setFile(String(one))} options={files.map((one) => ({ value: one, label: one === 'server' ? t('settings.all_modes') : t('settings.only', { mode: t(`mode.${one}`) }) }))} />
                </Line>
            </Card>
            {query.data ? <Form key={`${file}${query.data.sum}`} data={query.data} /> : <Pending error={query.error} again={query.refetch} />}
        </div>
    );
}

function Form({ data }: { data: Sheet }) {
    const { t, problem } = useWords();
    const creates = useServerPermission('file.create');
    const updates = useServerPermission('file.update');
    const speaks = useServerPermission('control.console');
    const writes = creates && updates;
    const [values, setValues] = useState<Record<string, string | null>>({});
    const [search, setSearch] = useState('');
    const running = data.state === 'running';
    const [now, setNow] = useState(true);
    const changed = data.rows.filter((row) => row.id in values && values[row.id] !== row.value);
    const save = useChange(
        (api) => api.send<{ told: boolean }>('put', 'settings', { file: data.file, sum: data.sum, now: now && running && speaks, values: Object.fromEntries(changed.map((row) => [row.id, values[row.id]])) }),
        ({ told }) => {
            setValues({});
            toast.success(t(told ? 'settings.told' : now && running && speaks ? 'saved_untold' : 'saved'));
        },
    );
    useNavigationBlocker(() => changed.length > 0 && !save.isSuccess, { confirm: sure(t('leave_page')) });
    const wanted = search.trim().toLocaleLowerCase();
    const shown = data.rows.filter((row) => !wanted || `${t(`set.${row.id}`)} ${row.id}`.toLocaleLowerCase().includes(wanted));
    const bad = changed.some((row) => wrong(row, values[row.id]!));
    return (
        <>
            {data.egg && <Alert type='warning'>{t('settings.egg')}</Alert>}
            {!data.there && <Quiet>{t('settings.new_file', { name: data.path })}</Quiet>}
            <div className='cstwo-bar'><Input type='search' aria-label={t('settings.search')} placeholder={t('settings.search')} value={search} onChange={(event) => setSearch(event.target.value)} /></div>
            {shown.length === 0 && <Quiet>{t('settings.nothing')}</Quiet>}
            {GROUPS.filter((group) => shown.some((row) => row.group === group)).map((group) => (
                <Card key={group} title={t(`group.${group}`)}>
                    {shown.filter((row) => row.group === group).map((row) => (
                        <div key={row.id} className='cstwo-field'>
                            <div className='cstwo-about'>
                                <label htmlFor={`cstwo-${row.id}`}>{t(`set.${row.id}`)}</label>
                                <Quiet><bdi dir='ltr'>{row.id}</bdi></Quiet>
                            </div>
                            <div className='cstwo-control'>
                                <Field row={row} value={row.id in values ? values[row.id]! : row.value} disabled={!writes} onChange={(value) => setValues((old) => ({ ...old, [row.id]: value }))} />
                                {wrong(row, values[row.id] ?? null) && <p className='cstwo-wrong'>{t('settings.between', { min: row.min ?? 0, max: row.max ?? 0 })}</p>}
                            </div>
                        </div>
                    ))}
                </Card>
            ))}
            <Quiet>{t('settings.rest')}</Quiet>
            {changed.length > 0 && (
                <div className='cstwo-save'>
                    <span>{t('settings.count', { count: changed.length })}</span>
                    {running && speaks && <Switch checked={now} onChange={setNow} label={t('settings.now')} />}
                    <Button isSecondary color='grey' className='cstwo-text' onClick={() => { save.reset(); setValues({}); }}>{t('discard')}</Button>
                    <Button disabled={bad} isLoading={save.isPending} onClick={() => save.mutate()}>{t('save')}</Button>
                    {!!save.error && <p role='alert' className='cstwo-wrong'>{problem(save.error)}</p>}
                </div>
            )}
        </>
    );
}
