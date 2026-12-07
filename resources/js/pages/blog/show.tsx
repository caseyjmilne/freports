import { Head } from '@inertiajs/react';

type Post = {
    title: string;
    slug: string;
    body: string | null;
    published_at: string | null;
};

export default function Show({ post }: { post: Post }) {
    return (
        <>
            <Head title={post.title} />
            <article className="mx-auto max-w-3xl px-4 py-12">
                <h1 className="text-3xl font-bold">{post.title}</h1>
                {post.published_at && (
                    <p className="mt-2 text-sm text-gray-500">
                        {new Date(post.published_at).toLocaleDateString()}
                    </p>
                )}
                <div className="mt-8 whitespace-pre-line">{post.body}</div>
            </article>
        </>
    );
}