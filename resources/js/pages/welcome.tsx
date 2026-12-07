import { Link } from '@inertiajs/react';

type Post = {
    title: string;
    slug: string;
    published_at: string | null;
};

export default function Welcome({ posts }: { posts: Post[] }) {

    return (
        <>
            <section className="mx-auto max-w-3xl px-4 py-12">
                <h2 className="text-2xl font-bold">Latest posts</h2>
                <ul className="mt-6 space-y-4">
                    {posts.map((post) => (
                        <li key={post.slug}>
                            <Link href={`/blog/${post.slug}`} className="font-semibold hover:underline">
                                {post.title}
                            </Link>
                        </li>
                    ))}
                </ul>
            </section>
        </>
    );
}