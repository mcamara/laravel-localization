type Route = (...args: any[]) => { url: string }

/** The locales in config/localization.php. */
export type Locale = (typeof locales)[number]

/** Wayfinder 0.1 writes `zh-Hans` as `zhHans`. */
type Camel<L extends string> = L extends `${infer Start}-${infer End}` ? `${Start}${Capitalize<Camel<End>>}` : L
type Key = Locale | Camel<Locale>

/** For `{ en, nl, comments: … }`: the functions of `en` and `nl` as one, plus the routes below it. */
type Localized<T> = T extends Route
    ? T
    : (Extract<keyof T, Key> extends never ? unknown : T[Extract<keyof T, Key>]) & {
          [K in Exclude<keyof T, Key>]: Localized<T[K]>
      }

// Also because <html lang="nl-BE"> is the locale "nl_BE".
const isSame = (a: string, b: string): boolean => a.replace(/[-_]/g, '') === b.replace(/[-_]/g, '')

const define = (target: object, key: string, get: () => unknown) =>
    Object.defineProperty(target, key, { get, enumerable: true, configurable: true })

/** A copy of a function of Wayfinder and of everything on it, such as `show.url()` and `show.form.get()`. */
const copy = (find: () => any, example: any): any => {
    const result = (...args: unknown[]) => find()(...args)

    for (const key of Object.keys(example)) {
        const child = typeof example[key] === 'function' ? copy(() => find()[key], example[key]) : null
        define(result, key, () => child ?? find()[key])
    }

    return result
}

let current = (): string | undefined => {
    if (typeof document === 'undefined') {
        throw new Error('There is no <html lang> on the server. Call setLocale(), or pass the locale to localized().')
    }

    return document.documentElement.lang
}

/** For apps that get the locale from somewhere else than `<html lang>`, and for server-side rendering. */
export const setLocale = (locale: () => string | undefined): void => {
    current = locale
}

/**
 * Wayfinder writes one function per locale for each localized route: `{ en, nl }`. This turns them into one function,
 * which uses the current locale each time you call it: `localized(posts).show(post)`.
 *
 * With `localized(posts, 'nl')`, all links are in that locale.
 */
export const localized = <T extends object>(routes: T, locale?: Locale): Localized<T> => {
    const tree = routes as Record<string, any>
    const available = Object.keys(tree).filter((key) => locales.some((locale) => isSame(locale, key)))

    const find = () => {
        const wanted = String(locale ?? current())
        const key = available.find((key) => isSame(key, wanted))

        if (key === undefined) {
            throw new Error(`This route exists in [${available.join(', ')}], but not in [${wanted}].`)
        }

        return tree[key]
    }

    const result = available[0] === undefined ? {} : copy(find, tree[available[0]])

    for (const key of Object.keys(tree).filter((key) => !available.includes(key))) {
        const child = typeof tree[key] === 'function' ? tree[key] : localized(tree[key], locale)
        define(result, key, () => child)
    }

    return result
}
