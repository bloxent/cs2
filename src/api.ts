import { http, useCurrentServerRequired } from '@pterodactyl/sdk';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { answered } from './here';

export interface Job {
    id: number;
    kind: string;
    status: 'running' | 'done' | 'failed' | 'cancelled';
    step: string;
    note: string | null;
    about: { name?: string; tag?: string; left?: number };
    cancellable: boolean;
    at: string;
    percent: number | null;
}
export interface Change {
    id: number;
    kind: string;
    area: string;
    about: { name?: string; tag?: string; count?: number; of?: string; self?: boolean };
    at: string;
    by: string | null;
    undone: boolean;
    off: boolean;
}
export interface Overview {
    state: string;
    reads: boolean;
    job: Job | null;
    most: number | null;
    memory: { now: number; limit: number };
    up: number;
    look: { map: string | null; name: string | null; version: string | null; humans: number | null; bots: number | null; most: number | null } | null;
    mode: string | null;
    address: string | null;
    keep: { repair: boolean; restart: boolean; pending: boolean; note: string | null };
    version: string | null;
    problems: { word: string; level: 'bad' | 'note'; to: string | null }[];
    parts: { metamod: boolean; sharp: boolean; line: 'on' | 'off' | 'missing' | 'unreadable' } | null;
    changes: Change[];
}
export type Kind = 'map' | 'workshop' | 'collection';
export interface Favourite {
    kind: Kind;
    value: string;
    mode: string | null;
    name: string;
}
export interface Maps {
    state: string;
    reads: boolean;
    maps: { name: string; kind: 'official' | 'own'; modes: string[] }[];
    modes: string[];
    now: string | null;
    favourites: Favourite[];
    cycle: { maps: string[]; mode: string | null } | null;
    sum: string;
    group: string;
    start: { map: string | null; mode: string | null; open: boolean; group: string | null };
}
export interface Player {
    id: number;
    name: string;
    steam: string | null;
    bot: boolean;
    time: string | null;
    ping: number | null;
    loss: number | null;
}
export interface People {
    state: string;
    status: { map: string | null; humans: number | null; bots: number | null; most: number | null; players: Player[] } | null;
    raw: string | null;
    at: number | null;
}
export interface Row {
    id: string;
    group: string;
    kind: 'text' | 'secret' | 'switch' | 'number' | 'decimal' | 'choice';
    value: string | null;
    set: boolean;
    min: number | null;
    max: number | null;
    choices: string[];
}
export interface Sheet {
    state: string;
    file: string;
    files: string[];
    there: boolean;
    rows: Row[];
    sum: string;
    path: string;
    egg: boolean;
}
export type From = { repo?: string; tag?: string; at?: string } | null;
export interface Plugins {
    state: string;
    online: boolean;
    line: string;
    metamod: { there: boolean; from: From };
    sharp: { there: boolean; from: From };
    plugins: { name: string; on: boolean; whole: boolean; from: From }[];
    arrivals: { name: string; size: number; changed: string }[];
}
export interface Person {
    was: string;
    name: string;
    identity: string;
    steam: string | null;
    flags: string[];
    groups: string[];
    immunity: number | null;
    more: boolean;
}
export interface Admins {
    state: string;
    sharp: boolean;
    people: Person[] | null;
    groups: Person[] | null;
    remarks: boolean;
    sum: string;
}

type Refusal = { response?: { data?: { stop?: string; about?: Record<string, string | number> } } } | null;
/** The word a refusal of ours carries. */
export const stopOf = (error: unknown) => (error as Refusal)?.response?.data?.stop;
export const aboutOf = (error: unknown) => (error as Refusal)?.response?.data?.about ?? {};

export function useApi() {
    const server = useCurrentServerRequired();
    const uuid = server.attributes.uuid;
    const base = `/api/client/servers/${uuid}/extensions/cs2`;
    const client = useQueryClient();
    const key = (name: string) => ['cs2', uuid, name];
    return {
        uuid,
        key,
        client,
        /** Everything on the page may be old after a change. The question whether the page is shown at all is not. */
        renew: () => client.invalidateQueries({ queryKey: ['cs2', uuid], predicate: (query) => query.queryKey[2] !== 'here' }),
        get: async <T>(path: string, params?: object) => answered<T>((await http.get<T>(`${base}/${path}`, { params, timeout: 60_000 })).data),
        send: async <T>(method: 'post' | 'put' | 'delete', path: string, data?: unknown) => answered<T>((await http.request<T>({ method, url: `${base}/${path}`, data, timeout: 120_000 })).data),
        power: (signal: 'start' | 'stop') => http.post(`/api/client/servers/${uuid}/power`, { signal }),
    };
}
export type Api = ReturnType<typeof useApi>;

/** A part of the page: asked once, again after a while or on request. */
export function useRead<T>(name: string, path: string, options: { every?: number | false; enabled?: boolean } = {}) {
    const api = useApi();
    return useQuery({ queryKey: api.key(name), queryFn: () => api.get<T>(path), staleTime: 8000, retry: false, refetchInterval: options.every ?? false, enabled: options.enabled ?? true });
}

export function useChange<T, V = void>(run: (api: Api, value: V) => Promise<T>, done?: (data: T, value: V) => void) {
    const api = useApi();
    return useMutation({
        mutationFn: (value: V) => run(api, value),
        onSuccess: (data, value) => {
            void api.renew();
            done?.(data, value);
        },
    });
}

/** Sends a file straight to the node, as the file manager of the panel does. */
export async function upload(api: Api, file: File, onPercent: (percent: number) => void) {
    const to = await api.send<{ url: string; folder: string; most: number }>('post', 'plugins/upload');
    if (to.most && file.size > to.most * 1_048_576) throw { response: { data: { stop: 'too_big' } } };
    const body = new FormData();
    body.append('files', file, file.name);
    await new Promise<void>((resolve, reject) => {
        const fail = () => reject({ response: { data: { stop: 'upload' } } });
        const request = new XMLHttpRequest();
        request.upload.onprogress = (event) => event.lengthComputable && onPercent(Math.round((100 * event.loaded) / event.total));
        request.onload = () => (request.status < 300 ? resolve() : fail());
        request.onerror = fail;
        request.open('POST', `${to.url}&directory=${encodeURIComponent(to.folder)}`);
        request.send(body);
    });
}
