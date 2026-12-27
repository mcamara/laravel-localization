// Checked with TypeScript, never run. Every line after @ts-expect-error has to be an error.
import login from './generated/routes/login'
import posts from './generated/routes/posts'
import { type Locale, localized, setLocale } from './generated/wayfinder/localized'

const { archive, export: download, show, update } = localized(posts)

// The same arguments and result as the function that Wayfinder wrote.
type Same<A, B> = [A] extends [B] ? ([B] extends [A] ? true : false) : false
export const parameters: Same<Parameters<typeof show>, Parameters<typeof posts.show.nl>> = true
export const result: Same<ReturnType<typeof update>, ReturnType<typeof posts.update.nl>> = true
export const form: Same<ReturnType<typeof update.form>, ReturnType<typeof posts.update.nl.form>> = true
export const method: 'put' = update(1).method

show(1)
show({ slug: 'x' }, { query: { page: 2 } })
show.url({ post: 'x' })
archive({ year: 2026 })
archive([2026, 12])
download()
localized(login)()
localized(login).store()
localized(posts, 'fr').show(1)
localized(posts, 'nl' as Locale).show(1)
setLocale(() => 'nl')

// @ts-expect-error The parameter is missing.
show()
// @ts-expect-error The route key is `slug`.
show({ id: 1 })
// @ts-expect-error The year is missing.
archive({ month: 1 })
// @ts-expect-error No such route.
localized(posts).shwo(1)
// @ts-expect-error No such locale.
localized(posts, 'xx')

// A translated path with another parameter name.
declare const mismatch: { en: (args: { post: number }) => { url: string }; nl: (args: { bericht: number }) => { url: string } }
// @ts-expect-error
localized(mismatch)({ post: 1 })
