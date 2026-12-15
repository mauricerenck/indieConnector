<template>
    <div
        v-for="reply in this.tree"
        :key="reply.id"
        :class="`${reply.response_parent === postId ? 'top-lvl' : 'sub-lvl'}`"
    >
        <div class="single-response">
            <img :src="reply.source_avatar" :alt="reply.source_name" :title="reply.source_name" />
            <div class="username">
                <strong>{{ reply.source_name }}</strong>
                <a :href="reply.source_profile_url" target="_blank">({{ reply.source_profile_url }})</a>
            </div>

            <div class="date">{{ this.$library.dayjs(reply.created_at).format('YYYY-MM-DD HH:mm') }}</div>
            <div class="content" v-html="reply.response_content" />
            <div class="line"></div>
            <k-button-group class="response-actions">
                <k-button
                    :icon="reply.response_source"
                    :link="reply.source_profile_url"
                    target="_blank"
                    variant="filled"
                />
                <k-button
                    icon="chat"
                    variant="filled"
                    :dialog="`icReplyToPost/${reply.response_source}/${reply.external_id}`"
                />
            </k-button-group>
        </div>
        <NestedResponses :items="items" :parentId="reply.external_id" :postId="postId" />
    </div>
</template>
<script>
export default {
    props: {
        items: Array,
        parentId: {
            type: String,
            default: null,
        },
        postId: {
            type: String,
            default: null,
        },
    },
    computed: {
        tree() {
            return this.items.filter(item => {
                return item.response_parent === this.parentId
            })
        },
    },
}
</script>
<style>
.indieconnector-response-drawer {
    .top-lvl {
        background: var(--color-white);
        border: 1px solid var(--color-gray-300);
        border-radius: var(--rounded-md);
        margin-bottom: var(--spacing-4);
    }

    .top-lvl:has(.sub-lvl) .single-response,
    .sub-lvl .single-response {
        .line {
            display: inline-block;
        }
    }

    .sub-lvl:last-of-type .single-response {
        .line {
            display: none;
        }
    }

    .single-response {
        display: grid;
        grid-template-columns: 60px 1fr auto;
        grid-template-areas:
            'avatar username date'
            'line text text'
            'line actions actions';
        gap: var(--spacing-4);
        padding: var(--spacing-4);

        img {
            grid-area: avatar;
            width: 60px;
            border-radius: var(--rounded-md);
        }

        .username {
            grid-area: username;

            a {
                margin-left: 0.5rem;
                color: var(--color-gray-600);
            }
        }

        .date {
            grid-area: date;
            text-align: right;
            color: var(--color-gray-600);
        }

        .line {
            display: none;
            grid-area: line;
            width: 2px;
            background: var(--color-gray-300);
            align-self: stretch;
            justify-self: center;
        }

        .response-actions {
            grid-area: actions;
            justify-self: end;
            margin-top: var(--spacing-2);
        }

        .content {
            grid-area: text;
            line-height: 1.4;
            a {
                color: var(--color-blue-750);
            }
        }
    }
}
</style>
