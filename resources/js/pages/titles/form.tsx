import { Head, Link, useForm } from '@inertiajs/react';
import { Plus, X } from 'lucide-react';
import { BookCover } from '@/components/library/book-cover';
import { Field, NativeSelect, Textarea } from '@/components/library/field';
import { Page, PageHeader } from '@/components/library/page';
import { RuleNotice } from '@/components/library/rule-notice';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import catalogue from '@/routes/catalogue';
import titles from '@/routes/titles';

type TitleForm = {
    id: number;
    isbn13: string | null;
    title: string;
    subtitle: string | null;
    edition: string | null;
    publisher: string | null;
    published_year: number | null;
    call_number: string | null;
    language: string;
    summary: string | null;
    authors: string[];
    subjects: string[];
};

export default function TitleFormPage({
    title,
    subjects,
}: {
    title: TitleForm | null;
    subjects: string[];
}) {
    const form = useForm({
        title: title?.title ?? '',
        subtitle: title?.subtitle ?? '',
        authors: title?.authors.length ? title.authors : [''],
        isbn13: title?.isbn13 ?? '',
        publisher: title?.publisher ?? '',
        published_year: title?.published_year
            ? String(title.published_year)
            : '',
        edition: title?.edition ?? '',
        call_number: title?.call_number ?? '',
        language: title?.language ?? 'en',
        subjects_text: (title?.subjects ?? []).join(', '),
        summary: title?.summary ?? '',
    });
    const errors = form.errors as Record<string, string | undefined>;
    const setAuthor = (i: number, v: string) =>
        form.setData(
            'authors',
            form.data.authors.map((a, j) => (j === i ? v : a)),
        );

    const submit = () => {
        form.transform(({ subjects_text, ...data }) => ({
            ...data,
            subjects: subjects_text
                .split(',')
                .map((s) => s.trim())
                .filter(Boolean),
            authors: data.authors.map((a) => a.trim()).filter(Boolean),
            published_year:
                data.published_year === '' ? null : Number(data.published_year),
        }));
        if (title) {
            form.put(titles.update.url(title.id));
        } else {
            form.post(titles.store.url());
        }
    };

    const authorError =
        errors.authors ??
        Object.entries(errors).find(([k]) => k.startsWith('authors.'))?.[1];
    const subjectList = 'subject-suggestions';

    return (
        <>
            <Head title={title ? `Edit ${title.title}` : 'Add a title'} />
            <Page>
                <PageHeader
                    title={title ? 'Edit the record' : 'Add a title'}
                    description={
                        title
                            ? 'Changes show in the catalogue straight away. Copies and loans are not affected.'
                            : 'Describe the book once. Each physical copy gets its own barcode on the next page.'
                    }
                />
                <form
                    className="mt-8 grid gap-10 lg:grid-cols-[minmax(0,1fr)_14rem]"
                    onSubmit={(e) => {
                        e.preventDefault();
                        submit();
                    }}
                >
                    <div className="grid max-w-2xl gap-6">
                        <RuleNotice message={errors.rule} />
                        <Field label="Title" error={errors.title}>
                            {(p) => (
                                <Input
                                    {...p}
                                    value={form.data.title}
                                    onChange={(e) =>
                                        form.setData('title', e.target.value)
                                    }
                                    className="font-book text-lg"
                                    required
                                />
                            )}
                        </Field>
                        <Field
                            label="Subtitle"
                            optional
                            error={errors.subtitle}
                        >
                            {(p) => (
                                <Input
                                    {...p}
                                    value={form.data.subtitle}
                                    onChange={(e) =>
                                        form.setData('subtitle', e.target.value)
                                    }
                                />
                            )}
                        </Field>

                        <fieldset className="grid gap-2">
                            <legend className="mb-1.5 text-sm font-medium">
                                Authors, in the order credited
                            </legend>
                            {form.data.authors.map((author, i) => (
                                <div key={i} className="flex gap-2">
                                    <Input
                                        aria-label={`Author ${i + 1}`}
                                        value={author}
                                        onChange={(e) =>
                                            setAuthor(i, e.target.value)
                                        }
                                        aria-invalid={
                                            errors[`authors.${i}`]
                                                ? true
                                                : undefined
                                        }
                                        placeholder="Ursula K. Le Guin"
                                    />
                                    {form.data.authors.length > 1 && (
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            aria-label={`Remove author ${i + 1}`}
                                            onClick={() =>
                                                form.setData(
                                                    'authors',
                                                    form.data.authors.filter(
                                                        (_, j) => j !== i,
                                                    ),
                                                )
                                            }
                                        >
                                            <X />
                                        </Button>
                                    )}
                                </div>
                            ))}
                            {authorError && (
                                <p className="text-sm font-medium text-destructive">
                                    {authorError}
                                </p>
                            )}
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                className="justify-self-start"
                                onClick={() =>
                                    form.setData('authors', [
                                        ...form.data.authors,
                                        '',
                                    ])
                                }
                            >
                                <Plus aria-hidden="true" /> Add another author
                            </Button>
                        </fieldset>

                        <div className="grid gap-6 sm:grid-cols-2">
                            <Field
                                label="ISBN-13"
                                optional
                                error={errors.isbn13}
                                hint="Hyphens and spaces are fine."
                            >
                                {(p) => (
                                    <Input
                                        {...p}
                                        inputMode="numeric"
                                        className="code-id"
                                        value={form.data.isbn13}
                                        onChange={(e) =>
                                            form.setData(
                                                'isbn13',
                                                e.target.value,
                                            )
                                        }
                                    />
                                )}
                            </Field>
                            <Field
                                label="Call number"
                                optional
                                error={errors.call_number}
                                hint="Printed on the spine label, e.g. 823.914 ISH."
                            >
                                {(p) => (
                                    <Input
                                        {...p}
                                        className="code-id"
                                        value={form.data.call_number}
                                        onChange={(e) =>
                                            form.setData(
                                                'call_number',
                                                e.target.value,
                                            )
                                        }
                                    />
                                )}
                            </Field>
                            <Field
                                label="Publisher"
                                optional
                                error={errors.publisher}
                            >
                                {(p) => (
                                    <Input
                                        {...p}
                                        value={form.data.publisher}
                                        onChange={(e) =>
                                            form.setData(
                                                'publisher',
                                                e.target.value,
                                            )
                                        }
                                    />
                                )}
                            </Field>
                            <Field
                                label="Year published"
                                optional
                                error={errors.published_year}
                            >
                                {(p) => (
                                    <Input
                                        {...p}
                                        inputMode="numeric"
                                        className="figures"
                                        value={form.data.published_year}
                                        onChange={(e) =>
                                            form.setData(
                                                'published_year',
                                                e.target.value,
                                            )
                                        }
                                    />
                                )}
                            </Field>
                            <Field
                                label="Edition"
                                optional
                                error={errors.edition}
                            >
                                {(p) => (
                                    <Input
                                        {...p}
                                        value={form.data.edition}
                                        onChange={(e) =>
                                            form.setData(
                                                'edition',
                                                e.target.value,
                                            )
                                        }
                                    />
                                )}
                            </Field>
                            <Field label="Language" error={errors.language}>
                                {(p) => (
                                    <NativeSelect
                                        {...p}
                                        value={form.data.language}
                                        onChange={(e) =>
                                            form.setData(
                                                'language',
                                                e.target.value,
                                            )
                                        }
                                    >
                                        <option value="en">English</option>
                                        <option value="ar">Arabic</option>
                                        <option value="fr">French</option>
                                        <option value="de">German</option>
                                        <option value="es">Spanish</option>
                                    </NativeSelect>
                                )}
                            </Field>
                        </div>

                        <Field
                            label="Subjects"
                            optional
                            error={
                                errors.subjects ??
                                Object.entries(errors).find(([k]) =>
                                    k.startsWith('subjects.'),
                                )?.[1]
                            }
                            hint="Separate with commas. Existing subjects are suggested as you type."
                        >
                            {(p) => (
                                <>
                                    <Input
                                        {...p}
                                        list={subjectList}
                                        value={form.data.subjects_text}
                                        onChange={(e) =>
                                            form.setData(
                                                'subjects_text',
                                                e.target.value,
                                            )
                                        }
                                    />
                                    <datalist id={subjectList}>
                                        {subjects.map((s) => (
                                            <option key={s} value={s} />
                                        ))}
                                    </datalist>
                                </>
                            )}
                        </Field>
                        <Field label="Summary" optional error={errors.summary}>
                            {(p) => (
                                <Textarea
                                    {...p}
                                    rows={5}
                                    className="font-book text-base"
                                    value={form.data.summary}
                                    onChange={(e) =>
                                        form.setData('summary', e.target.value)
                                    }
                                />
                            )}
                        </Field>

                        <div className="flex gap-3">
                            <Button
                                type="submit"
                                size="lg"
                                disabled={form.processing}
                            >
                                {form.processing && <Spinner />}
                                {title
                                    ? 'Save changes'
                                    : 'Add to the catalogue'}
                            </Button>
                            <Button asChild variant="ghost" size="lg">
                                <Link
                                    href={
                                        title
                                            ? catalogue.show(title.id)
                                            : catalogue.index()
                                    }
                                >
                                    Cancel
                                </Link>
                            </Button>
                        </div>
                    </div>
                    <aside className="hidden lg:block" aria-label="Preview">
                        <p className="mb-2 text-sm text-muted-foreground">
                            On the shelf it will look like this
                        </p>
                        <BookCover
                            title={form.data.title || 'Untitled'}
                            authors={form.data.authors.filter(Boolean)}
                            callNumber={form.data.call_number || null}
                        />
                    </aside>
                </form>
            </Page>
        </>
    );
}
