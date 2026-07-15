import { writable } from 'svelte/store';

export type QueryPrimitive = string | number | boolean | null | undefined;
export type QueryValue = QueryPrimitive | QueryPrimitive[];

export interface EntityReference {
  id: number | null;
  [key: string]: unknown;
}

export interface FieldEffect {
  rule?: string;
  name?: string;
  arguments?: unknown;
  client?: boolean;
  server?: boolean;
  [key: string]: unknown;
}

export interface RuntimeField {
  modelType: string;
  required: boolean;
  options: unknown[];
  relation?: Record<string, unknown> | null;
  transforms: FieldEffect[];
  validation: FieldEffect[];
  [key: string]: unknown;
}

export interface InputFieldSchema {
  type?: string;
  required?: boolean;
  default?: unknown;
  values?: unknown[];
  aliases?: string[];
  [key: string]: unknown;
}

export interface CommandSchema {
  method: string;
  fields: Record<string, InputFieldSchema>;
  invalidates: string[];
}

export interface CompiledRoute {
  path: string;
  methods: string[];
  pathParameterSeparator: string;
  contentType: string;
  primaryResource: string | null;
  initialData: Record<string, unknown>;
  initialInput: Record<string, unknown>;
  fields: Record<string, Record<string, RuntimeField>>;
  input: Record<string, Record<string, InputFieldSchema>>;
  aliases: Record<string, string | string[]>;
  commands: Record<string, CommandSchema>;
  invalidations: Record<string, string[]>;
}

export interface ApiEnvelope<T = unknown> {
  message?: string;
  warning?: string;
  debug?: unknown;
  data: T;
  log?: unknown;
  [key: string]: unknown;
}

export interface ApiConfig {
  apiBaseUrl?: string;
  token?: string;
  headers?: Record<string, string>;
  getApiBaseUrl?: () => string;
  getToken?: () => string;
  getHeaders?: () => Record<string, string>;
  fetch?: typeof globalThis.fetch;
  onResponse?: (response: ApiEnvelope) => void;
  onInvalidate?: (event: InvalidationEvent) => void;
}

export interface InvalidationEvent {
  route: string;
  resource: string | null;
  method: string;
  command?: string;
  targets: string[];
  response: ApiEnvelope;
}

export interface BackendCommandContract {
  input: Record<string, unknown>;
  output: unknown;
}

export type EmptyCommandMap = Record<never, BackendCommandContract>;

export interface ValidationResult {
  valid: boolean;
  errors: Record<string, string>;
}

export interface BackendState<TRecord> {
  data: TRecord;
  rows: TRecord[];
  response: ApiEnvelope | null;
  loading: boolean;
  operation: string | null;
  error: string;
  errors: Record<string, string>;
}

export class ApiError extends Error {
  status: number;
  payload: unknown;

  constructor(message: string, status: number, payload: unknown) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.payload = payload;
  }
}

export class ValidationError extends Error {
  errors: Record<string, string>;

  constructor(errors: Record<string, string>) {
    const firstError = Object.values(errors)[0];
    super(firstError ? String(firstError) : 'Eingaben sind ungültig');
    this.name = 'ValidationError';
    this.errors = errors;
  }
}

const resolveConfigValue = (
  getter: (() => string) | undefined,
  value: string | undefined
) => (typeof getter === 'function' ? getter() : value ?? '');

const resolveHeaders = (config: ApiConfig) => ({
  ...(config.headers ?? {}),
  ...(typeof config.getHeaders === 'function' ? config.getHeaders() : {})
});

const queryString = (query: Record<string, QueryValue> = {}) => {
  const params = new URLSearchParams();
  for (const [key, value] of Object.entries(query)) {
    if (value === null || value === undefined || value === '') continue;
    const values = Array.isArray(value) ? value : [value];
    for (const item of values) {
      if (item !== null && item !== undefined && item !== '') {
        params.append(key, String(item));
      }
    }
  }
  const encoded = params.toString();
  return encoded ? `?${encoded}` : '';
};

const endpointUrl = (
  route: CompiledRoute,
  config: ApiConfig,
  query: Record<string, QueryValue> = {},
  id?: number | string
) => {
  const base = resolveConfigValue(config.getApiBaseUrl, config.apiBaseUrl).replace(/\/+$/, '');
  if (!base) throw new Error('API Base URL fehlt');
  const routePath = route.path.replace(/^\/+/, '');
  const path = routePath ? `${base}/${routePath}` : `${base}/`;
  const parameter = id === undefined || id === null || id === ''
    ? ''
    : `${route.pathParameterSeparator}${encodeURIComponent(String(id))}`;
  return `${path}${parameter}${queryString(query)}`;
};

const isFormData = (value: unknown): value is FormData =>
  typeof FormData !== 'undefined' && value instanceof FormData;

export const requestBackend = async <T = unknown>(
  route: CompiledRoute,
  config: ApiConfig,
  method: string,
  options: {
    query?: Record<string, QueryValue>;
    id?: number | string;
    body?: unknown;
    headers?: Record<string, string>;
  } = {}
): Promise<ApiEnvelope<T>> => {
  const fetchImpl = config.fetch ?? globalThis.fetch;
  if (typeof fetchImpl !== 'function') throw new Error('fetch ist nicht verfügbar');

  const headers = { ...resolveHeaders(config), ...(options.headers ?? {}) };
  const token = resolveConfigValue(config.getToken, config.token);
  if (token) headers.Authorization = `Bearer ${token}`;

  let body: BodyInit | undefined;
  if (options.body !== undefined) {
    if (isFormData(options.body)) {
      body = options.body;
    } else {
      headers['Content-Type'] = headers['Content-Type'] ?? route.contentType;
      body = typeof options.body === 'string' ? options.body : JSON.stringify(options.body);
    }
  }

  const response = await fetchImpl(endpointUrl(route, config, options.query, options.id), {
    method: method.toUpperCase(),
    headers,
    body
  });
  const text = await response.text();
  let payload: ApiEnvelope<T>;
  try {
    payload = text ? JSON.parse(text) : ({ data: {} } as ApiEnvelope<T>);
  } catch {
    payload = { data: {} as T, warning: 'Antwort ist kein JSON' };
  }
  if (!response.ok) {
    const message = String(payload.warning || payload.message || `HTTP ${response.status}`);
    throw new ApiError(message, response.status, payload);
  }
  config.onResponse?.(payload);
  return payload;
};

const primaryFields = (route: CompiledRoute) =>
  route.primaryResource ? route.fields[route.primaryResource] : undefined;

export const createInitialData = (route: CompiledRoute) => ({
  ...(route.initialData ?? {})
});

export const createInitialInput = (route: CompiledRoute) => {
  const result = { ...(route.initialInput ?? {}) };
  const fields = route.input.POST ?? {};
  for (const [name, field] of Object.entries(fields)) {
    if ('default' in field) result[name] = field.default;
  }
  return result;
};

export const normalizeRecord = <T extends Record<string, unknown>>(
  route: CompiledRoute,
  record: T,
  resourceName = route.primaryResource
): T => {
  if (!record || typeof record !== 'object' || !resourceName) return record;
  const fields = route.fields[resourceName] ?? {};
  const result: Record<string, unknown> = { ...record };

  for (const [name, field] of Object.entries(fields)) {
    if (!(name in result)) continue;
    const value = result[name];
    if (['id', 'int', 'position', 'float'].includes(field.modelType)) {
      if (value === null || value === '') {
        result[name] = null;
      } else {
        const numeric = Number(value);
        result[name] = Number.isFinite(numeric) ? numeric : value;
      }
    } else if (field.modelType === 'bool') {
      result[name] = value === true || value === 1 || value === '1';
    } else if (field.modelType === 'fkey' && value && typeof value === 'object') {
      const relation = { ...(value as EntityReference) };
      const id = Number(relation.id);
      relation.id = Number.isFinite(id) && id > 0 ? id : null;
      result[name] = relation;
    } else if (field.modelType === 'rkey' && Array.isArray(value)) {
      const relatedTable = String(field.relation?.table ?? '');
      result[name] = relatedTable
        ? value.map((entry) => normalizeRecord(route, entry as Record<string, unknown>, relatedTable))
        : value;
    }
  }
  return result as T;
};

const isEmpty = (value: unknown) => {
  if (value === null || value === undefined || value === '') return true;
  if (typeof value === 'string') return value.trim() === '';
  if (typeof value === 'object' && !Array.isArray(value) && value !== null && 'id' in value) {
    const id = (value as EntityReference).id;
    return id === null || id === undefined || Number(id) <= 0;
  }
  return false;
};

const ruleArguments = (effect: FieldEffect) =>
  typeof effect.arguments === 'object' && effect.arguments !== null
    ? (effect.arguments as Record<string, unknown>)
    : {};

const validationMessage = (
  name: string,
  config: InputFieldSchema,
  fallback: string,
  key = 'message'
) => String(config[key] ?? fallback.replace('{field}', name));

export const validateInput = (
  route: CompiledRoute,
  input: Record<string, unknown>,
  method = 'POST',
  inputFields?: Record<string, InputFieldSchema>
): ValidationResult => {
  const errors: Record<string, string> = {};
  const fieldsForResource = primaryFields(route);
  const normalizedMethod = method.toUpperCase();
  const fields = inputFields ?? route.input[normalizedMethod] ?? {};

  for (const [name, config] of Object.entries(fields)) {
    const value = input[name];
    const field = fieldsForResource?.[name];
    const required = Boolean(config.required || (normalizedMethod === 'POST' && field?.required));
    if (required && isEmpty(value)) {
      errors[name] = validationMessage(name, config, '{field} fehlt', 'required_message');
      continue;
    }
    if (isEmpty(value)) continue;

    const type = String(config.type ?? field?.modelType ?? 'string').toLowerCase();
    if ((type === 'int' || type === 'integer') && !/^[-+]?\d+$/.test(String(value))) {
      errors[name] = validationMessage(name, config, '{field} muss eine ganze Zahl sein');
      continue;
    }
    if ((type === 'number' || type === 'float') && !Number.isFinite(Number(value))) {
      errors[name] = validationMessage(name, config, '{field} muss eine Zahl sein');
      continue;
    }
    if (type === 'boolean' && ![true, false, 0, 1, '0', '1'].includes(value as never)) {
      errors[name] = validationMessage(name, config, '{field} muss ein Wahrheitswert sein');
      continue;
    }
    if ((type === 'email' || field?.modelType === 'email') &&
      !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(value))) {
      errors[name] = validationMessage(name, config, '{field} ist keine gültige E-Mail-Adresse');
      continue;
    }

    const options = Array.isArray(config.values) && config.values.length
      ? config.values
      : field?.options ?? [];
    if (options.length && !options.includes(value)) {
      errors[name] = validationMessage(name, config, '{field} enthält einen ungültigen Wert');
      continue;
    }

    for (const effect of field?.validation ?? []) {
      if (effect.client === false) continue;
      const args = ruleArguments(effect);
      if (effect.rule === 'length') {
        const max = Number(effect.arguments ?? args.max ?? args.length);
        if (Number.isFinite(max) && String(value).length > max) {
          errors[name] = String(args.message ?? `${name} ist zu lang`);
        }
      } else if (effect.rule === 'range') {
        const numeric = Number(value);
        const min = Number(args.min);
        const max = Number(args.max);
        if ((Number.isFinite(min) && numeric < min) || (Number.isFinite(max) && numeric > max)) {
          errors[name] = String(args.message ?? `${name} liegt ausserhalb des erlaubten Bereichs`);
        }
      } else if (effect.rule === 'dateformat' && Number.isNaN(Date.parse(String(value)))) {
        errors[name] = String(args.message ?? `${name} enthält kein gültiges Datum`);
      }
      if (errors[name]) break;
    }
  }
  return { valid: Object.keys(errors).length === 0, errors };
};

const normalizeValue = (field: RuntimeField | undefined, value: unknown) => {
  let normalized = value;
  for (const transform of field?.transforms ?? []) {
    if (transform.client === false) continue;
    if (transform.name === 'trim' && typeof normalized === 'string') normalized = normalized.trim();
    if (transform.name === 'lowercase' && typeof normalized === 'string') normalized = normalized.toLowerCase();
    if (transform.name === 'string' && normalized !== null && normalized !== undefined) normalized = String(normalized);
  }
  if (field?.modelType === 'fkey' && typeof normalized === 'object' && normalized !== null && 'id' in normalized) {
    normalized = (normalized as EntityReference).id;
  }
  if (
    ['id', 'int', 'position', 'float', 'fkey'].includes(field?.modelType ?? '') &&
    normalized !== '' &&
    normalized !== null &&
    normalized !== undefined
  ) {
    const numeric = Number(normalized);
    if (Number.isFinite(numeric)) normalized = numeric;
  }
  if (field?.modelType === 'bool') normalized = normalized ? 1 : 0;
  return normalized;
};

export const prepareInput = (
  route: CompiledRoute,
  input: Record<string, unknown>,
  method = 'POST',
  inputFields?: Record<string, InputFieldSchema>,
  applyDefaults = false
) => {
  const normalizedInput = { ...input };
  for (const [target, rawSources] of Object.entries(route.aliases ?? {})) {
    if (target in normalizedInput) continue;
    const sources = Array.isArray(rawSources) ? rawSources : [rawSources];
    const source = sources.find((candidate) => candidate in normalizedInput);
    if (source) normalizedInput[target] = normalizedInput[source];
  }

  const result: Record<string, unknown> = {};
  const fieldsForResource = primaryFields(route);
  const fields = inputFields ?? route.input[method.toUpperCase()] ?? {};
  for (const [name, config] of Object.entries(fields)) {
    if (!(name in normalizedInput)) {
      if (applyDefaults && 'default' in config) result[name] = config.default;
      continue;
    }
    let value = normalizeValue(fieldsForResource?.[name], normalizedInput[name]);
    if (config.empty_as_null && isEmpty(value)) value = null;
    if (value === null && 'default' in config) value = config.default;
    result[name] = value;
  }
  return result;
};

const assertMethod = (route: CompiledRoute, method: string) => {
  if (!route.methods.includes(method)) {
    throw new Error(`${method} ist für ${route.path || '/'} nicht freigegeben`);
  }
};

export const prepareCompiledInput = (
  route: CompiledRoute,
  input: Record<string, unknown>,
  method = 'POST',
  fields?: Record<string, InputFieldSchema>,
  applyDefaults = false
) => {
  const prepared = prepareInput(route, input, method, fields, applyDefaults);
  const validation = validateInput(route, prepared, method, fields);
  if (!validation.valid) throw new ValidationError(validation.errors);
  return prepared;
};

export const createBackendClient = <
  TRecord extends Record<string, unknown>,
  TInput extends Record<string, unknown>,
  TCommands extends { [K in keyof TCommands]: BackendCommandContract } = EmptyCommandMap
>(route: CompiledRoute, config: ApiConfig) => {
  const request = async <T = unknown>(
    method: string,
    options: {
      query?: Record<string, QueryValue>;
      id?: number | string;
      body?: unknown;
      headers?: Record<string, string>;
      command?: string;
      invalidates?: string[];
    } = {}
  ) => {
    const normalizedMethod = method.toUpperCase();
    assertMethod(route, normalizedMethod);
    const { command, invalidates = [], ...requestOptions } = options;
    const response = await requestBackend<T>(route, config, normalizedMethod, requestOptions);
    const targets = Array.from(new Set([
      ...(route.invalidations?.[normalizedMethod] ?? []),
      ...invalidates
    ])).filter(Boolean);
    if (targets.length) {
      config.onInvalidate?.({
        route: route.path,
        resource: route.primaryResource,
        method: normalizedMethod,
        ...(command ? { command } : {}),
        targets,
        response
      });
    }
    return response;
  };

  const checkedInput = (
    method: string,
    input: Record<string, unknown>,
    fields?: Record<string, InputFieldSchema>,
    applyDefaults = false
  ) => {
    return prepareCompiledInput(route, input, method, fields, applyDefaults);
  };

  return {
    request,
    async list(query: Record<string, QueryValue> = {}): Promise<TRecord[]> {
      const response = await request<Record<string, TRecord[]> | TRecord[]>('GET', { query });
      const data = response.data;
      if (Array.isArray(data)) return data.map((record) => normalizeRecord(route, record));
      const rows = route.primaryResource ? data?.[route.primaryResource] : [];
      return Array.isArray(rows) ? rows.map((record) => normalizeRecord(route, record)) : [];
    },
    async get(id: number | string, query: Record<string, QueryValue> = {}): Promise<TRecord> {
      const response = await request<TRecord>('GET', { id, query });
      return normalizeRecord(route, response.data);
    },
    async create(input: TInput) {
      return (await request('POST', { body: checkedInput('POST', input) })).data;
    },
    async replace(id: number | string, input: TInput) {
      const body = checkedInput('PUT', { ...input, id });
      return (await request('PUT', { body })).data;
    },
    async update(id: number | string, input: Partial<TInput>) {
      const body = checkedInput('PATCH', { ...input, id });
      return (await request('PATCH', { body })).data;
    },
    async remove(id: number | string, input: Record<string, unknown> = {}) {
      const body = { ...prepareInput(route, input, 'DELETE'), id };
      const validation = validateInput(route, body, 'DELETE');
      if (!validation.valid) throw new ValidationError(validation.errors);
      return (await request('DELETE', { body })).data;
    },
    async command<TName extends Extract<keyof TCommands, string>>(
      name: TName,
      input: TCommands[TName]['input']
    ): Promise<TCommands[TName]['output']> {
      const command = route.commands?.[name];
      if (!command) throw new Error(`Kommando ${name} ist für ${route.path || '/'} nicht definiert`);
      const method = command.method.toUpperCase();
      const body = checkedInput(method, input, command.fields ?? {}, true);
      const response = await request<TCommands[TName]['output']>(method, {
        body,
        command: name,
        invalidates: command.invalidates ?? []
      });
      return response.data;
    }
  };
};

export const createBackendStore = <
  TRecord extends Record<string, unknown>,
  TInput extends Record<string, unknown>,
  TCommands extends { [K in keyof TCommands]: BackendCommandContract } = EmptyCommandMap
>(route: CompiledRoute, config: ApiConfig) => {
  const initialData = createInitialData(route) as TRecord;
  const initialState: BackendState<TRecord> = {
    data: initialData,
    rows: [],
    response: null,
    loading: false,
    operation: null,
    error: '',
    errors: {}
  };
  const store = writable(initialState);
  const client = createBackendClient<TRecord, TInput, TCommands>(route, {
    ...config,
    onResponse: (response) => {
      config.onResponse?.(response);
      store.update((state) => ({ ...state, response }));
    }
  });

  const execute = async <T>(operation: string, task: () => Promise<T>, apply?: (value: T) => void) => {
    store.update((state) => ({ ...state, loading: true, operation, error: '', errors: {} }));
    try {
      const value = await task();
      if (apply) apply(value);
      store.update((state) => ({ ...state, loading: false, operation: null }));
      return value;
    } catch (error) {
      const errors = error instanceof ValidationError ? error.errors : {};
      const message = error instanceof Error ? error.message : String(error);
      store.update((state) => ({ ...state, loading: false, operation: null, error: message, errors }));
      throw error;
    }
  };

  return {
    subscribe: store.subscribe,
    request: client.request,
    list: (query: Record<string, QueryValue> = {}) =>
      execute('list', () => client.list(query), (rows) => {
        store.update((state) => ({ ...state, rows }));
      }),
    get: (id: number | string, query: Record<string, QueryValue> = {}) =>
      execute('get', () => client.get(id, query), (data) => {
        store.update((state) => ({ ...state, data }));
      }),
    create: (input: TInput) => execute('create', () => client.create(input)),
    replace: (id: number | string, input: TInput) =>
      execute('replace', () => client.replace(id, input)),
    update: (id: number | string, input: Partial<TInput>) =>
      execute('update', () => client.update(id, input)),
    remove: (id: number | string, input: Record<string, unknown> = {}) =>
      execute('delete', () => client.remove(id, input)),
    command: <TName extends Extract<keyof TCommands, string>>(
      name: TName,
      input: TCommands[TName]['input']
    ) => execute(`command:${name}`, () => client.command(name, input)),
    reset: () => store.set({ ...initialState, data: createInitialData(route) as TRecord })
  };
};
