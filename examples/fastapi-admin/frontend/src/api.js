export async function api(path, { method = 'GET', body } = {}) {
  let response
  try {
    response = await fetch('/api/' + path, {
      method,
      headers: body === undefined ? undefined : { 'Content-Type': 'application/json' },
      body: body === undefined ? undefined : JSON.stringify(body),
    })
  } catch {
    throw new Error('Could not reach the admin panel.')
  }
  if (response.status === 204) return

  const result = await response.json().catch(() => null)
  if (!response.ok || !result) {
    const message = result?.error?.message || result?.detail
    const error = new Error(typeof message === 'string' ? message : 'Could not read the panel response.')
    error.sessionExpired = response.status === 401 && result?.detail === 'Panel login required'
    throw error
  }
  return result
}

export async function allResources(name) {
  const records = []
  while (true) {
    const { data, meta } = await api(`resources/${name}?limit=100&offset=${records.length}`)
    records.push(...data)
    if (!data.length || records.length >= meta.total) return records
  }
}
