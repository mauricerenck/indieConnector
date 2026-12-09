<template>
    <k-drawer v-bind="$props">
        <k-box
            v-if="this.replyCreated"
            key="created"
            theme="positive"
            text="Your reply has been published."
            style="margin-bottom: var(--spacing-6)"
        />
        <k-box
            v-else-if="this.replyCreated === false"
            key="not-created"
            theme="negative"
            text="Your reply could not be published. Please try again."
            style="margin-bottom: var(--spacing-6)"
        />

        <k-box theme="text">
            <k-text v-html="post.postContent" />
        </k-box>

        <div v-if="isLoading">Loading</div>
        <div v-else>
            <k-headline tag="h4">Likes</k-headline>
            <div class="avatar-list">
                <div v-for="value in likeResponses" :key="value.id">
                    <img :src="value.source_avatar" :alt="value.source_name" :title="value.source_name" />
                </div>
            </div>

            <k-headline tag="h4">Reposts</k-headline>
            <div class="avatar-list">
                <div v-for="value in repostResponses" :key="value.id">
                    <img :src="value.source_avatar" :alt="value.source_name" :title="value.source_name" />
                </div>
            </div>

            <k-headline tag="h4">Replies</k-headline>
            <div class="reply-list">
                <div v-for="value in replyResponses" :key="value.id">
                    <img :src="value.source_avatar" :alt="value.source_name" :title="value.source_name" />
                    <div class="username">
                        <strong>{{ value.source_name }}</strong>
                        <a :href="value.source_profile_url" target="_blank">({{ value.source_profile_url }})</a>
                    </div>
                    <div class="date">{{ this.$library.dayjs(value.created_at).format('YYYY-MM-DD HH:mm') }}</div>
                    <div class="content" v-html="value.response_content" />
                </div>
            </div>
        </div>

        <div class="k-table k-komments-to-margin">
            <table style="table-layout: auto">
                <tbody>
                    <tr>
                        <th data-mobile="true">Created at</th>
                        <td data-mobile="true">
                            {{ this.$library.dayjs(post.sentDate).format('YYYY-MM-DD HH:mm') }}
                        </td>
                    </tr>
                    <!-- <tr>
                        <th data-mobile="true">Author</th>
                        <td data-mobile="true">{{ comment.authorname }}</td>
                    </tr>
                    <tr>
                        <th data-mobile="true">Email</th>
                        <td data-mobile="true">{{ comment.authoremail }}</td>
                    </tr>
                    <tr>
                        <th data-mobile="true">URL</th>
                        <td data-mobile="true">{{ comment.authorurl }}</td>
                    </tr>
                    <tr v-if="comment.spamlevel > 0">
                        <th data-mobile="true">Spamlevel</th>
                        <td data-mobile="true">
                            <k-progress :value="comment.spamlevel" />
                        </td>
                    </tr> -->
                </tbody>
            </table>
        </div>

        <k-textarea-field
            :autofocus="true"
            :label="`Reply`"
            :value="replyText"
            @input="replyText = $event"
            style="margin-bottom: var(--spacing-2); margin-top: var(--spacing-6)"
        />

        <k-button
            key="green"
            theme="green"
            variant="filled"
            @click="this.sendReply"
            :icon="isSending ? loader : null"
            :disabled="isSending"
            v-if="this.replyMode && !this.editMode"
        >
            Send reply
        </k-button>
    </k-drawer>
</template>

<script>
export default {
    mixins: ['drawer'],
    props: {
        post: {
            type: Object,
            default: {},
        },
    },
    data() {
        this.getResponses()
        return {
            // originPublished: this.comment.published,
            // replyCreated: null,
            isSending: false,
            isLoading: true,
            responses: [],
            // editMode: false,
            // replyMode: false,
            // newText: this.comment.content || '',
            // newName: this.comment.authorname || '',
            // newUrl: this.comment.authorurl || '',
            // newMail: this.comment.authoremail || '',
        }
    },
    computed: {
        likeResponses() {
            return this.responses.filter(resp => resp.response_type === 'like-of')
        },
        repostResponses() {
            return this.responses.filter(resp => resp.response_type === 'repost-of')
        },
        replyResponses() {
            return this.responses.filter(resp => resp.response_type === 'in-reply-to')
        },
    },

    mounted() {
        this.getResponses()
    },
    methods: {
        getResponses() {
            panel.api.get(`indieconnector/responses/drawer/${this.post.id}`).then(response => {
                console.log(response)
                this.responses = response
                this.isLoading = false
            })
            // .then(() => {
            //     //                     if (this.newResponses > 0 && this.processed > 0) {
            //     //                         this.processResponses()
            //     //                         return Promise.resolve()
            //     //                     }
            //     //
            //     //                     this.button.label = `Check due URLs for responses`
            //     //                     this.button.icon = 'checklist'
            //     //                     this.processRunning = false
            //     //                     panel.reload()
            // })
        },
        sendReply() {
            this.isSending = true
            // panel.api
            //     .post(`komments/reply/${this.comment.id}`, {
            //         comment: this.replyText,
            //         pageUuid: this.comment.pageuuid,
            //         language: this.comment.language,
            //     })
            //     .then((response) => {
            //         this.originPublished = response['published']
            //         this.comment.published = response['published']
            //         this.replyCreated = response['created']
            //         this.isSending = false
            //         this.toggleReplyMode()
            //         this.replyText = ''
            //     })
            //     .catch(() => {
            //         this.replyCreated = false
            //         this.isSending = false
            //         this.toggleReplyMode()
            //     })
        },
    },
}
</script>

<style lang="css">
h4 {
    margin-top: var(--spacing-8);
    margin-bottom: var(--spacing-4);
}

.avatar-list {
    display: flex;
    gap: var(--spacing-2);
    flex-wrap: wrap;

    img {
        width: 60px;
        border-radius: var(--rounded-md);
    }
}

.reply-list {
    > div {
        display: grid;
        grid-template-columns: 60px 1fr auto;
        grid-template-areas:
            'avatar username date'
            'avatar text text';
        gap: var(--spacing-4);

        margin-bottom: var(--spacing-4);
        padding: var(--spacing-4);
        background: var(--color-white);
        border: 1px solid var(--color-gray-300);
        border-radius: var(--rounded-md);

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
