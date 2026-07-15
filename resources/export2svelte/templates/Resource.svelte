<script lang="ts">
  import { createEventDispatcher, onMount } from 'svelte';
  import type { ApiEnvelope, InvalidationEvent } from './runtime';
  import {
    create__ROUTE_NAME__Input,
    create__ROUTE_NAME__Store,
    type __ROUTE_NAME__CommandInput,
    type __ROUTE_NAME__CommandName,
    type __ROUTE_NAME__CommandOutput,
    type __ROUTE_NAME__Input,
    type __ROUTE_NAME__Query
  } from '__MODULE__';

  export let apiBaseUrl = '';
  export let token = '';
  export let headers: Record<string, string> = {};
  export let autoLoad = false;
  export let query: __ROUTE_NAME__Query = {};
  export let initial: Partial<__ROUTE_NAME__Input> = {};
  export let onResponse: ((response: ApiEnvelope) => void) | undefined = undefined;
  export let onInvalidate: ((event: InvalidationEvent) => void) | undefined = undefined;

  const dispatch = createEventDispatcher();
  const resource = create__ROUTE_NAME__Store({
    getApiBaseUrl: () => apiBaseUrl,
    getToken: () => token,
    getHeaders: () => headers,
    onResponse,
    onInvalidate: (event) => {
      onInvalidate?.(event);
      dispatch('invalidate', event);
    }
  });
  let input = create__ROUTE_NAME__Input(initial);
  export let state = $resource;
  $: state = $resource;

  async function run<T>(operation: string, task: () => Promise<T>): Promise<T> {
    try {
      const result = await task();
      dispatch('success', { operation, result });
      return result;
    } catch (error) {
      dispatch('error', { operation, error });
      throw error;
    }
  }

  export function reset(next: Partial<__ROUTE_NAME__Input> = initial) {
    input = create__ROUTE_NAME__Input(next);
    resource.reset();
  }

  export const load = (nextQuery: __ROUTE_NAME__Query = query) =>
    run('list', () => resource.list(nextQuery));
  export const get = (id: number | string, nextQuery: __ROUTE_NAME__Query = query) =>
    run('get', () => resource.get(id, nextQuery));
  export const create = (payload: __ROUTE_NAME__Input = input) =>
    run('create', () => resource.create(payload));
  export const replace = (id: number | string, payload: __ROUTE_NAME__Input = input) =>
    run('replace', () => resource.replace(id, payload));
  export const update = (id: number | string, payload: Partial<__ROUTE_NAME__Input> = input) =>
    run('update', () => resource.update(id, payload));
  export const remove = (id: number | string, payload: Record<string, unknown> = {}) =>
    run('delete', () => resource.remove(id, payload));
  export function command<TName extends __ROUTE_NAME__CommandName>(
    name: TName,
    payload: __ROUTE_NAME__CommandInput<TName>
  ): Promise<__ROUTE_NAME__CommandOutput<TName>> {
    return run(`command:${String(name)}`, () => resource.command(name, payload));
  }
  export const request = resource.request;

  onMount(() => {
    if (autoLoad && __CAN_LIST__) void load();
  });
</script>

<slot
  data={state.data}
  rows={state.rows}
  response={state.response}
  loading={state.loading}
  error={state.error}
  errors={state.errors}
  {input}
  {load}
  {get}
  {create}
  {replace}
  {update}
  {remove}
  {command}
  {request}
  {reset}
/>
